<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceDeviceLog;
use App\Models\BiometricDevice;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HikvisionService
{
    /**
     * Process an incoming HTTP event / Webhook from a HIKVISION device
     * Supports both raw JSON and multipart/form-data
     */
    public function processWebhookEvent(Request $request): array
    {
        $rawEvent = $this->extractEventData($request);

        if (!$rawEvent) {
            return [
                'success' => false,
                'message' => 'No recognizable Hikvision event payload found.',
                'code' => 400
            ];
        }

        // Extract event fields
        $deviceIp = $rawEvent['ipAddress'] ?? $request->ip();
        $dateTimeStr = $rawEvent['dateTime'] ?? Carbon::now('Asia/Phnom_Penh')->toIso8601String();
        
        // In Hikvision ISAPI, event details can be at top-level or under AccessControllerEvent
        $accessEvent = $rawEvent['AccessControllerEvent'] ?? $rawEvent;
        
        $employeeNo = trim((string) ($accessEvent['employeeNoString'] ?? $accessEvent['employeeNo'] ?? ''));
        $cardNo = trim((string) ($accessEvent['cardNo'] ?? ''));
        $verifyMode = strtolower((string) ($accessEvent['currentVerifyMode'] ?? $accessEvent['verifyMode'] ?? 'unknown'));
        $rawEventType = strtolower((string) ($rawEvent['eventType'] ?? ''));
        $eventType = (string) ($accessEvent['attendanceStatus'] ?? $rawEvent['eventType'] ?? 'scan');
        $deviceName = (string) ($accessEvent['deviceName'] ?? $rawEvent['eventDescription'] ?? 'Hikvision Terminal');

        // Associate device if exists by IP
        $device = BiometricDevice::where('ip_address', $deviceIp)->first();
        if (!$device && $deviceIp) {
            // Find device where IP might be in private/local range or matches
            $device = BiometricDevice::where('is_active', true)->first();
        }

        // Ignore Hikvision heartbeat / door / system events that carry no employee or card identifier
        if ($rawEventType === 'heartbeat' || ($employeeNo === '' && $cardNo === '')) {
            if ($device) {
                $update = [
                    'last_sync_at' => Carbon::now('Asia/Phnom_Penh'),
                    'last_status' => 'ONLINE',
                ];
                if (
                    empty($device->status_message)
                    || str_contains((string) $device->status_message, '[]')
                    || $device->last_status !== 'ONLINE'
                ) {
                    $update['status_message'] = 'ម៉ាស៊ីនកំពុងតភ្ជាប់ធម្មតា (ONLINE)';
                }
                $device->update($update);
            }

            return [
                'success' => true,
                'ignored' => true,
                'message' => 'Ignored heartbeat or non-user system event',
            ];
        }

        // Try to match officer / user
        $user = $this->findMatchingUser($employeeNo, $cardNo);

        $scanDateTime = $this->parseDateTime($dateTimeStr);
        $scanDateTimeStr = $scanDateTime->toDateTimeString();
        $scanDate = $scanDateTime->toDateString();
        $scanTime = $scanDateTime->format('H:i');
        $logEmployeeNo = $employeeNo ?: $cardNo;

        // Deduplicate retried webhook deliveries for the exact same scan
        $alreadyLogged = AttendanceDeviceLog::where('device_id', $device?->id)
            ->where('employee_no', $logEmployeeNo)
            ->where('scan_time', $scanDateTimeStr)
            ->exists();

        if ($alreadyLogged) {
            return [
                'success' => true,
                'ignored' => true,
                'message' => 'Duplicate webhook event ignored',
                'employee_no' => $logEmployeeNo,
                'scan_time' => "{$scanDate} {$scanTime}",
            ];
        }

        // Save raw log
        $logStatus = $user ? 'PROCESSED' : 'UNMATCHED';
        $logNote = $user ? "ផ្គូផ្គងជាមួយ: {$user->name_kh} ({$user->id})" : "មិនអាចស្វែងរកមន្ត្រីដែលមានកូដ: {$logEmployeeNo}";

        $deviceLog = AttendanceDeviceLog::create([
            'device_id' => $device?->id,
            'user_id' => $user?->id,
            'employee_no' => $logEmployeeNo,
            'card_no' => $cardNo ?: null,
            'scan_time' => $scanDateTimeStr,
            'verify_mode' => $verifyMode,
            'event_type' => $eventType,
            'ip_address' => $deviceIp,
            'status' => $logStatus,
            'note' => $logNote,
            'raw_payload' => $rawEvent,
        ]);

        if ($device) {
            $device->update([
                'last_sync_at' => Carbon::now('Asia/Phnom_Penh'),
                'last_status' => 'ONLINE',
                'status_message' => "បានទទួល Event ពីមន្ត្រី [{$logEmployeeNo}] នៅម៉ោង " . Carbon::now('Asia/Phnom_Penh')->format('H:i:s'),
            ]);
        }

        // If user matched, update or create Attendance record
        $attendanceRecord = null;
        if ($user) {
            $attendanceRecord = $this->recordAttendance($user, $scanDate, $scanTime, $verifyMode, $device?->name ?: $deviceName);
        }

        return [
            'success' => true,
            'message' => $user ? 'Attendance recorded successfully' : 'Event logged but user not matched',
            'user_id' => $user?->id,
            'user_name' => $user?->name_kh ?: $user?->name,
            'employee_no' => $employeeNo,
            'scan_time' => "{$scanDate} {$scanTime}",
            'status' => $logStatus,
            'attendance_id' => $attendanceRecord?->id,
        ];
    }

    /**
     * Record or update daily attendance for the user
     */
    public function recordAttendance(User $user, string $date, string $time, string $verifyMode = 'device', string $source = 'Hikvision'): Attendance
    {
        $attendance = Attendance::where('user_id', $user->id)
            ->whereDate('date', $date)
            ->first();

        if (!$attendance) {
            // First scan of the day -> Check In
            $status = ($time > '09:00') ? 'LATE' : 'PRESENT';

            return Attendance::create([
                'user_id' => $user->id,
                'date' => $date,
                'status' => $status,
                'check_in_time' => $time,
                'check_out_time' => null,
                'note' => "Scan ពីម៉ាស៊ីន ({$verifyMode})",
            ]);
        }

        // If attendance already exists
        $currentCheckIn = $attendance->check_in_time ? Carbon::parse($attendance->check_in_time)->format('H:i') : null;
        $currentCheckOut = $attendance->check_out_time ? Carbon::parse($attendance->check_out_time)->format('H:i') : null;

        if (!$currentCheckIn) {
            // No check-in time yet
            $status = ($time > '09:00') ? 'LATE' : 'PRESENT';
            $attendance->update([
                'check_in_time' => $time,
                'status' => $attendance->status === 'PRESENT' ? $status : $attendance->status,
            ]);
            return $attendance;
        }

        // If scan is earlier than current check-in time, update check-in
        if ($time < $currentCheckIn) {
            $newStatus = ($time > '09:00') ? 'LATE' : 'PRESENT';
            $updateData = [
                'check_in_time' => $time,
                'status' => in_array($attendance->status, ['PRESENT', 'LATE']) ? $newStatus : $attendance->status,
            ];

            // If events arrive out-of-order (e.g. evening scan recorded before morning scan),
            // preserve the previous later scan as check-out when >= 10 minutes apart.
            $newCheckInCarbon = Carbon::parse("{$date} {$time}");
            $prevCheckInCarbon = Carbon::parse("{$date} {$currentCheckIn}");
            if (
                $newCheckInCarbon->diffInMinutes($prevCheckInCarbon) >= 10
                && (!$currentCheckOut || $currentCheckIn > $currentCheckOut)
            ) {
                $updateData['check_out_time'] = $currentCheckIn;
            }

            $attendance->update($updateData);
            return $attendance;
        }

        // If scan is later than current check-in time (Carbon 3: $earlier->diffInMinutes($later) is positive)
        $checkInCarbon = Carbon::parse("{$date} {$currentCheckIn}");
        $scanCarbon = Carbon::parse("{$date} {$time}");
        $diffMinutes = $checkInCarbon->diffInMinutes($scanCarbon);

        // Only count as check-out if at least 10 minutes after check-in, keeping the latest scan of the day
        if ($diffMinutes >= 10 && (!$currentCheckOut || $time > $currentCheckOut)) {
            $attendance->update([
                'check_out_time' => $time,
            ]);
        }

        return $attendance;
    }

    /**
     * Find matching user by employeeNoString or cardNo
     */
    public function findMatchingUser(?string $employeeNo, ?string $cardNo = null): ?User
    {
        if (empty($employeeNo) && empty($cardNo)) {
            return null;
        }

        // 1. Match by employee_code (Exact)
        if (!empty($employeeNo)) {
            $user = User::where('employee_code', $employeeNo)
                ->where('status', '!=', 'DISABLED')
                ->first();
            if ($user) return $user;

            // 1b. Match employee_code without leading zeros or spaces
            $cleanedCode = ltrim($employeeNo, '0');
            if ($cleanedCode !== $employeeNo && !empty($cleanedCode)) {
                $user = User::where('employee_code', $cleanedCode)
                    ->where('status', '!=', 'DISABLED')
                    ->first();
                if ($user) return $user;
            }

            // 2. Match by User ID
            if (is_numeric($employeeNo)) {
                $user = User::where('id', (int) $employeeNo)
                    ->where('status', '!=', 'DISABLED')
                    ->first();
                if ($user) return $user;
            }

            // 3. Match employeeNo against mef_card_number
            $user = User::where('mef_card_number', $employeeNo)
                ->where('status', '!=', 'DISABLED')
                ->first();
            if ($user) return $user;
        }

        // 4. Match by cardNo
        if (!empty($cardNo)) {
            $user = User::where('mef_card_number', $cardNo)
                ->where('status', '!=', 'DISABLED')
                ->first();
            if ($user) return $user;

            $user = User::where('employee_code', $cardNo)
                ->where('status', '!=', 'DISABLED')
                ->first();
            if ($user) return $user;
        }

        return null;
    }

    /**
     * Build configured HTTP client for Hikvision ISAPI (Digest Auth + self-signed HTTPS support)
     */
    protected function buildHttpClient(BiometricDevice $device, int $timeout = 10)
    {
        $username = $device->username ?: 'admin';
        $password = $device->password ?: '';

        $client = Http::withDigestAuth($username, $password)->timeout($timeout);

        if (strtoupper((string) $device->protocol) === 'HTTPS') {
            $client = $client->withoutVerifying();
        }

        return $client;
    }

    /**
     * Test connection to a Hikvision device via ISAPI
     */
    public function testDeviceConnection(BiometricDevice $device): array
    {
        $baseUrl = $device->base_url;

        try {
            // Query Device Information
            $response = $this->buildHttpClient($device, 6)
                ->get("{$baseUrl}/ISAPI/System/deviceInfo");

            if ($response->successful()) {
                $body = $response->body();
                
                // Parse XML or JSON
                $model = null;
                $serial = null;
                $deviceName = null;

                if (str_starts_with(trim($body), '{')) {
                    $json = json_decode($body, true);
                    $model = $json['DeviceInfo']['model'] ?? null;
                    $serial = $json['DeviceInfo']['serialNumber'] ?? null;
                    $deviceName = $json['DeviceInfo']['deviceName'] ?? null;
                } else {
                    // XML response
                    try {
                        $xml = simplexml_load_string($body);
                        if ($xml) {
                            $model = (string) ($xml->model ?? '');
                            $serial = (string) ($xml->serialNumber ?? '');
                            $deviceName = (string) ($xml->deviceName ?? '');
                        }
                    } catch (\Exception $e) {}
                }

                $device->update([
                    'last_status' => 'ONLINE',
                    'last_sync_at' => Carbon::now('Asia/Phnom_Penh'),
                    'model' => $model ?: $device->model,
                    'serial_number' => $serial ?: $device->serial_number,
                    'status_message' => 'បានតភ្ជាប់ជោគជ័យ (Connected)',
                ]);

                return [
                    'success' => true,
                    'status' => 'ONLINE',
                    'message' => 'បានតភ្ជាប់ទៅកាន់ម៉ាស៊ីន HIKVISION ដោយជោគជ័យ!',
                    'device_info' => [
                        'name' => $deviceName ?: $device->name,
                        'model' => $model ?: $device->model,
                        'serial_number' => $serial ?: $device->serial_number,
                    ],
                ];
            }

            $device->update([
                'last_status' => 'OFFLINE',
                'status_message' => "កំហុស HTTP Status: {$response->status()}",
            ]);

            return [
                'success' => false,
                'status' => 'OFFLINE',
                'message' => "មិនអាចតភ្ជាប់បានទេ (HTTP Error: {$response->status()})។ សូមពិនិត្យ IP, Port, Username និង Password។",
            ];
        } catch (\Exception $e) {
            $device->update([
                'last_status' => 'OFFLINE',
                'status_message' => 'កំហុសតភ្ជាប់: ' . $e->getMessage(),
            ]);

            return [
                'success' => false,
                'status' => 'OFFLINE',
                'message' => 'បរាជ័យក្នុងការតភ្ជាប់ទៅកាន់ម៉ាស៊ីន: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Sync attendance logs from Hikvision device for a given date via ISAPI (with pagination & deduplication)
     */
    public function syncDeviceEvents(BiometricDevice $device, string $date): array
    {
        $baseUrl = $device->base_url;
        $startTime = "{$date}T00:00:00+07:00";
        $endTime = "{$date}T23:59:59+07:00";

        $searchId = '1';
        $position = 0;
        $pageSize = 30; // Hikvision DS-K1T34x / MinMoe terminals cap maxResults at 30 per page
        $maxPages = 60; // Safety cap: up to 1,800 events/day

        $processedCount = 0;
        $matchedCount = 0;
        $skippedDuplicates = 0;

        try {
            for ($page = 0; $page < $maxPages; $page++) {
                $searchPayload = [
                    'AcsEventCond' => [
                        'searchID' => $searchId,
                        'searchResultPosition' => $position,
                        'maxResults' => $pageSize,
                        'major' => 5, // Access control event
                        'minor' => 0, // All access control minor events (face, fingerprint, card, etc.)
                        'startTime' => $startTime,
                        'endTime' => $endTime,
                    ],
                ];

                $response = $this->buildHttpClient($device, 12)
                    ->withHeaders(['Content-Type' => 'application/json'])
                    ->post("{$baseUrl}/ISAPI/AccessControl/AcsEvent?format=json", $searchPayload);

                if (!$response->successful()) {
                    $detail = '';
                    $errJson = $response->json();
                    if (is_array($errJson)) {
                        $subCode = $errJson['subStatusCode'] ?? $errJson['statusString'] ?? '';
                        $errMsg = $errJson['errorMsg'] ?? '';
                        $detail = trim(implode(' - ', array_filter([$subCode, $errMsg])));
                    }
                    $detailSuffix = $detail !== '' ? " ({$detail})" : '';

                    Log::warning('Hikvision ISAPI AcsEvent sync failed', [
                        'device_id' => $device->id,
                        'ip' => $device->ip_address,
                        'status' => $response->status(),
                        'body' => substr($response->body(), 0, 500),
                    ]);

                    $device->update([
                        'last_status' => 'OFFLINE',
                        'status_message' => "Sync បរាជ័យ (HTTP: {$response->status()}){$detailSuffix}",
                    ]);

                    return [
                        'success' => false,
                        'message' => "ម៉ាស៊ីនឆ្លើយតបបរាជ័យ (HTTP: {$response->status()}){$detailSuffix}",
                    ];
                }

                $data = $response->json();
                $acsEvent = $data['AcsEvent'] ?? [];
                $infoList = $acsEvent['InfoList'] ?? [];

                if (empty($infoList)) {
                    break;
                }

                foreach ($infoList as $item) {
                    $employeeNo = trim((string) ($item['employeeNoString'] ?? $item['employeeNo'] ?? ''));
                    $cardNo = trim((string) ($item['cardNo'] ?? ''));
                    if (empty($employeeNo) && empty($cardNo)) {
                        continue;
                    }

                    $timeStr = (string) ($item['time'] ?? "{$date}T08:00:00+07:00");
                    $verifyMode = (string) ($item['currentVerifyMode'] ?? 'device');

                    $scanDateTime = $this->parseDateTime($timeStr);
                    $scanDateTimeStr = $scanDateTime->toDateTimeString();
                    $scanDate = $scanDateTime->toDateString();
                    $scanTime = $scanDateTime->format('H:i');
                    $logEmployeeNo = $employeeNo ?: $cardNo;

                    // Deduplicate repeated manual/scheduled syncs for the exact same device scan
                    $alreadyLogged = AttendanceDeviceLog::where('device_id', $device->id)
                        ->where('employee_no', $logEmployeeNo)
                        ->where('scan_time', $scanDateTimeStr)
                        ->exists();

                    if ($alreadyLogged) {
                        $skippedDuplicates++;
                        continue;
                    }

                    $user = $this->findMatchingUser($employeeNo, $cardNo);

                    AttendanceDeviceLog::create([
                        'device_id' => $device->id,
                        'user_id' => $user?->id,
                        'employee_no' => $logEmployeeNo,
                        'card_no' => $cardNo ?: null,
                        'scan_time' => $scanDateTimeStr,
                        'verify_mode' => $verifyMode,
                        'event_type' => 'ISAPI_SYNC',
                        'ip_address' => $device->ip_address,
                        'status' => $user ? 'PROCESSED' : 'UNMATCHED',
                        'note' => $user ? "Sync ដោយជោគជ័យ: {$user->name_kh}" : "Sync រួច តែមិនមានមន្ត្រីកូដ {$logEmployeeNo}",
                        'raw_payload' => $item,
                    ]);

                    if ($user) {
                        $this->recordAttendance($user, $scanDate, $scanTime, $verifyMode, $device->name);
                        $matchedCount++;
                    }

                    $processedCount++;
                }

                $statusStrg = strtoupper((string) ($acsEvent['responseStatusStrg'] ?? 'OK'));
                $batchSize = max((int) ($acsEvent['numOfMatches'] ?? 0), count($infoList));
                $position += $batchSize;

                if ($statusStrg !== 'MORE') {
                    break;
                }
            }

            $device->update([
                'last_status' => 'ONLINE',
                'last_sync_at' => Carbon::now('Asia/Phnom_Penh'),
                'status_message' => "បាន Sync ជោគជ័យចំនួន {$matchedCount} នាក់ សម្រាប់ថ្ងៃ {$date}",
            ]);

            $dupNote = $skippedDuplicates > 0 ? " (រំលងស្ទួន {$skippedDuplicates})" : '';

            return [
                'success' => true,
                'message' => "បានទាញយកទិន្នន័យពីម៉ាស៊ីនដោយជោគជ័យចំនួន {$processedCount} កំណត់ត្រាថ្មី (ផ្គូផ្គងត្រូវ {$matchedCount} នាក់){$dupNote}",
                'processed_count' => $processedCount,
                'matched_count' => $matchedCount,
                'skipped_duplicates' => $skippedDuplicates,
            ];
        } catch (\Exception $e) {
            $device->update([
                'last_status' => 'OFFLINE',
                'status_message' => 'កំហុសពេល Sync: ' . $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => 'កំហុសពេលទាញយកទិន្នន័យ: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Helper to extract event data from JSON or multipart
     */
    protected function extractEventData(Request $request): ?array
    {
        // 1. Plain JSON request
        if ($request->isJson()) {
            return $request->json()->all();
        }

        // 2. Check for multipart/form-data field or uploaded file 'event_log' / 'json' / 'event'
        $eventJson = $request->input('event_log') ?: $request->input('json') ?: $request->input('event');
        if (!$eventJson) {
            foreach (['event_log', 'json', 'event'] as $fileKey) {
                if ($request->hasFile($fileKey)) {
                    $eventJson = @file_get_contents($request->file($fileKey)->getRealPath());
                    break;
                }
            }
        }
        if (is_string($eventJson) && $eventJson !== '') {
            $decoded = json_decode($eventJson, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        // 3. Raw Body
        $rawContent = $request->getContent();
        if (!empty($rawContent)) {
            // Check if raw body is JSON
            if (str_starts_with(trim($rawContent), '{')) {
                $decoded = json_decode($rawContent, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }

            // Multipart raw parsing (handles extra Content-Type / Content-Length part headers used by Hikvision MinMoe)
            if (str_contains($rawContent, 'name="event_log"')) {
                if (preg_match('/name="event_log".*?\r?\n\r?\n(\{.*?\})\s*\r?\n--/s', $rawContent, $matches)) {
                    $decoded = json_decode(trim($matches[1]), true);
                    if (is_array($decoded)) {
                        return $decoded;
                    }
                }
            }
        }

        // 4. Standard Form inputs
        $all = $request->all();
        if (!empty($all) && (isset($all['employeeNoString']) || isset($all['AccessControllerEvent']))) {
            return $all;
        }

        return null;
    }

    /**
     * Parse date string into Carbon Asia/Phnom_Penh
     */
    protected function parseDateTime(string $dateTimeStr): Carbon
    {
        try {
            return Carbon::parse($dateTimeStr)->setTimezone('Asia/Phnom_Penh');
        } catch (\Exception $e) {
            return Carbon::now('Asia/Phnom_Penh');
        }
    }
}
