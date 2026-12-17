<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceDeviceLog;
use App\Models\BiometricDevice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HikvisionAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $hrOfficer;

    private User $regularOfficer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'System Admin',
            'name_kh' => 'អ្នកគ្រប់គ្រងប្រព័ន្ធ',
            'level' => 'ADMIN',
            'status' => 'ACTIVE',
        ]);

        $this->hrOfficer = User::factory()->create([
            'name' => 'HR Officer',
            'name_kh' => 'មន្ត្រីវត្តមាន',
            'level' => 'USER',
            'status' => 'ACTIVE',
            'employee_code' => 'EMP001',
            'permissions' => ['attendances'],
        ]);

        $this->regularOfficer = User::factory()->create([
            'name' => 'Regular Officer',
            'name_kh' => 'មន្ត្រីទូទៅ',
            'level' => 'USER',
            'status' => 'ACTIVE',
            'employee_code' => 'EMP002',
            'permissions' => ['inbound-documents'],
        ]);
    }

    public function test_admin_can_crud_biometric_devices_and_password_is_hidden(): void
    {
        Sanctum::actingAs($this->admin);

        // Create
        $createRes = $this->postJson('/api/manage/biometric-devices', [
            'name' => 'Access Controller',
            'model' => 'DS-K1T341',
            'ip_address' => '172.27.4.241',
            'port' => 443,
            'protocol' => 'HTTPS',
            'username' => 'admin',
            'password' => 'SecretPass123!',
            'is_active' => true,
        ]);

        $createRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('device.name', 'Access Controller')
            ->assertJsonPath('device.protocol', 'HTTPS')
            ->assertJsonMissingPath('device.password');

        $deviceId = $createRes->json('device.id');

        // List
        $listRes = $this->getJson('/api/manage/biometric-devices');
        $listRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'devices')
            ->assertJsonMissingPath('devices.0.password');

        // Update (blank password keeps existing password)
        $updateRes = $this->putJson("/api/manage/biometric-devices/{$deviceId}", [
            'name' => 'Main Door Controller',
            'ip_address' => '172.27.4.241',
            'port' => 80,
            'protocol' => 'HTTP',
            'username' => 'admin',
            'password' => '',
            'is_active' => true,
        ]);

        $updateRes->assertStatus(200)
            ->assertJsonPath('device.name', 'Main Door Controller')
            ->assertJsonPath('device.protocol', 'HTTP');

        $this->assertSame('SecretPass123!', BiometricDevice::find($deviceId)->password);

        // Delete
        $this->deleteJson("/api/manage/biometric-devices/{$deviceId}")
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('biometric_devices', ['id' => $deviceId]);
    }

    public function test_officer_with_attendances_permission_can_access_biometric_devices_and_others_are_blocked(): void
    {
        Sanctum::actingAs($this->hrOfficer);
        $this->getJson('/api/manage/biometric-devices')
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        Sanctum::actingAs($this->regularOfficer);
        $this->getJson('/api/manage/biometric-devices')
            ->assertStatus(403);
    }

    public function test_device_connection_supports_https_xml_device_info(): void
    {
        $device = BiometricDevice::create([
            'name' => 'Access Controller',
            'ip_address' => '172.27.4.241',
            'port' => 443,
            'protocol' => 'HTTPS',
            'username' => 'admin',
            'password' => 'SecretPass123!',
            'is_active' => true,
        ]);

        Http::fake([
            '172.27.4.241*/ISAPI/System/deviceInfo' => Http::response(
                '<?xml version="1.0" encoding="UTF-8"?><DeviceInfo><deviceName>TR-Entrance</deviceName><model>DS-K1T671M</model><serialNumber>SN-998877</serialNumber></DeviceInfo>',
                200,
                ['Content-Type' => 'application/xml']
            ),
        ]);

        Sanctum::actingAs($this->admin);
        $res = $this->postJson("/api/manage/biometric-devices/{$device->id}/test");

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'ONLINE')
            ->assertJsonPath('device_info.model', 'DS-K1T671M')
            ->assertJsonPath('device_info.serial_number', 'SN-998877');

        $device->refresh();
        $this->assertSame('ONLINE', $device->last_status);
        $this->assertSame('DS-K1T671M', $device->model);
    }

    public function test_sync_paginates_records_checkin_and_checkout_correctly_and_deduplicates(): void
    {
        $device = BiometricDevice::create([
            'name' => 'Access Controller',
            'ip_address' => '172.27.4.241',
            'port' => 80,
            'protocol' => 'HTTP',
            'username' => 'admin',
            'password' => 'SecretPass123!',
            'is_active' => true,
        ]);

        $date = '2026-12-17';

        // Simulate 2-page ISAPI response (MORE -> OK), including out-of-order scans for EMP002
        Http::fake([
            '172.27.4.241*/ISAPI/AccessControl/AcsEvent*' => Http::sequence()
                ->push([
                    'AcsEvent' => [
                        'responseStatusStrg' => 'MORE',
                        'numOfMatches' => 2,
                        'InfoList' => [
                            [
                                'employeeNoString' => 'EMP001',
                                'time' => "{$date}T08:05:00+07:00",
                                'currentVerifyMode' => 'face',
                            ],
                            [
                                'employeeNoString' => 'EMP002',
                                'time' => "{$date}T17:15:00+07:00", // Evening scan arrives first
                                'currentVerifyMode' => 'fingerprint',
                            ],
                        ],
                    ],
                ], 200)
                ->push([
                    'AcsEvent' => [
                        'responseStatusStrg' => 'OK',
                        'numOfMatches' => 3,
                        'InfoList' => [
                            [
                                'employeeNoString' => 'EMP001',
                                'time' => "{$date}T12:00:00+07:00",
                                'currentVerifyMode' => 'face',
                            ],
                            [
                                'employeeNoString' => 'EMP001',
                                'time' => "{$date}T17:30:00+07:00",
                                'currentVerifyMode' => 'face',
                            ],
                            [
                                'employeeNoString' => 'EMP002',
                                'time' => "{$date}T08:10:00+07:00", // Morning scan arrives second
                                'currentVerifyMode' => 'card',
                            ],
                        ],
                    ],
                ], 200)
                // Second sync call returns the same events -> all should be deduplicated
                ->push([
                    'AcsEvent' => [
                        'responseStatusStrg' => 'OK',
                        'numOfMatches' => 2,
                        'InfoList' => [
                            [
                                'employeeNoString' => 'EMP001',
                                'time' => "{$date}T08:05:00+07:00",
                                'currentVerifyMode' => 'face',
                            ],
                            [
                                'employeeNoString' => 'EMP001',
                                'time' => "{$date}T17:30:00+07:00",
                                'currentVerifyMode' => 'face',
                            ],
                        ],
                    ],
                ], 200),
        ]);

        Sanctum::actingAs($this->admin);

        // First sync
        $sync1 = $this->postJson("/api/manage/biometric-devices/{$device->id}/sync", ['date' => $date]);
        $sync1->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('processed_count', 5)
            ->assertJsonPath('matched_count', 5)
            ->assertJsonPath('skipped_duplicates', 0);

        // Verify Hikvision ISAPI strict schema: minor (not sub) and maxResults <= 30
        Http::assertSent(function ($request) {
            $cond = $request['AcsEventCond'] ?? [];
            return ($cond['major'] ?? null) === 5
                && ($cond['minor'] ?? null) === 0
                && !array_key_exists('sub', $cond)
                && ($cond['maxResults'] ?? 999) <= 30;
        });

        $this->assertSame(5, AttendanceDeviceLog::count());

        // EMP001: Check-in 08:05, latest Check-out 17:30 (Carbon 3 positive diff fix!)
        $att1 = Attendance::where('user_id', $this->hrOfficer->id)->whereDate('date', $date)->first();
        $this->assertNotNull($att1);
        $this->assertSame('PRESENT', $att1->status);
        $this->assertStringStartsWith('08:05', (string) $att1->check_in_time);
        $this->assertStringStartsWith('17:30', (string) $att1->check_out_time);

        // EMP002: Out-of-order scans -> Check-in 08:10, Check-out promoted to 17:15
        $att2 = Attendance::where('user_id', $this->regularOfficer->id)->whereDate('date', $date)->first();
        $this->assertNotNull($att2);
        $this->assertSame('PRESENT', $att2->status);
        $this->assertStringStartsWith('08:10', (string) $att2->check_in_time);
        $this->assertStringStartsWith('17:15', (string) $att2->check_out_time);

        // Second sync -> zero new logs, 2 skipped duplicates
        $sync2 = $this->postJson("/api/manage/biometric-devices/{$device->id}/sync", ['date' => $date]);
        $sync2->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('processed_count', 0)
            ->assertJsonPath('skipped_duplicates', 2);

        $this->assertSame(5, AttendanceDeviceLog::count());
    }

    public function test_webhook_ignores_heartbeat_and_empty_user_events_without_creating_unknown_logs(): void
    {
        $device = BiometricDevice::create([
            'name' => 'Access Controller',
            'ip_address' => '172.27.4.241',
            'port' => 80,
            'protocol' => 'HTTP',
            'username' => 'admin',
            'password' => 'SecretPass123!',
            'is_active' => true,
        ]);

        // 1. Heartbeat event
        $this->postJson('/api/attendance/hikvision/event', [
            'ipAddress' => '172.27.4.241',
            'eventType' => 'heartBeat',
            'dateTime' => '2026-12-17T09:36:00+07:00',
        ])->assertStatus(200)->assertJsonPath('data.ignored', true);

        // 2. AccessController system event without employeeNoString or cardNo
        $this->postJson('/api/attendance/hikvision/event', [
            'ipAddress' => '172.27.4.241',
            'eventType' => 'AccessControllerEvent',
            'dateTime' => '2026-12-17T09:36:05+07:00',
            'AccessControllerEvent' => [
                'deviceName' => 'Access Controller',
                'majorEventType' => 5,
                'subEventType' => 21,
            ],
        ])->assertStatus(200)->assertJsonPath('data.ignored', true);

        $this->assertSame(0, AttendanceDeviceLog::count());
        $this->assertSame('ONLINE', $device->fresh()->last_status);
    }

    public function test_webhook_parses_hikvision_multipart_event_log_with_extra_headers(): void
    {
        BiometricDevice::create([
            'name' => 'Access Controller',
            'ip_address' => '172.27.4.241',
            'port' => 80,
            'protocol' => 'HTTP',
            'username' => 'admin',
            'password' => 'SecretPass123!',
            'is_active' => true,
        ]);

        $boundary = 'MIME_boundary';
        $payload = json_encode([
            'ipAddress' => '172.27.4.241',
            'dateTime' => '2026-12-17T08:15:00+07:00',
            'eventType' => 'AccessControllerEvent',
            'AccessControllerEvent' => [
                'employeeNoString' => 'EMP001',
                'currentVerifyMode' => 'face',
                'attendanceStatus' => 'checkIn',
            ],
        ]);
        $rawBody = "--{$boundary}\r\n"
            . "Content-Disposition: form-data; name=\"event_log\"\r\n"
            . "Content-Type: application/json\r\n"
            . "Content-Length: " . strlen($payload) . "\r\n\r\n"
            . $payload . "\r\n"
            . "--{$boundary}--\r\n";

        $res = $this->call(
            'POST',
            '/api/attendance/hikvision/event',
            [],
            [],
            [],
            ['CONTENT_TYPE' => "multipart/form-data; boundary={$boundary}"],
            $rawBody
        );

        $res->assertStatus(200)
            ->assertJsonPath('data.success', true)
            ->assertJsonPath('data.status', 'PROCESSED')
            ->assertJsonPath('data.employee_no', 'EMP001');

        $this->assertSame(1, AttendanceDeviceLog::count());
        $att = Attendance::where('user_id', $this->hrOfficer->id)->whereDate('date', '2026-12-17')->first();
        $this->assertNotNull($att);
        $this->assertStringStartsWith('08:15', (string) $att->check_in_time);
    }
}
