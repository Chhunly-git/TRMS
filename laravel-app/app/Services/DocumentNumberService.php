<?php

namespace App\Services;

use App\Models\Department;
use App\Models\DocumentNumberCounter;
use App\Models\InboundDocumentResponse;
use App\Models\User;
use App\Models\WorkingGroup;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DocumentNumberService
{
    /**
     * បំលែងលេខអារ៉ាប់ (0-9) ទៅជាលេខខ្មែរ (០-៩)
     */
    public static function toKhmerDigits(string|int $number): string
    {
        $khmerDigits = ['០', '១', '២', '៣', '៤', '៥', '៦', '៧', '៨', '៩'];
        $arabicDigits = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        return str_replace($arabicDigits, $khmerDigits, (string) $number);
    }

    /**
     * រៀបចំទម្រង់លេខឯកសារផ្លូវការ: {seq}/{yy} ន.ប.ធ./{suffix} ជាលេខខ្មែរ
     * ឧទាហរណ៍: ០០១/២៦ ន.ប.ធ./ន.ក.ទ.
     */
    public static function formatNumber(int $seq, int $year, string $suffix, string $responseType = 'REPORT'): string
    {
        $paddedSeq = sprintf('%03d', $seq);
        $twoDigitYear = substr((string) $year, -2);

        $seqKh = self::toKhmerDigits($paddedSeq);
        $yearKh = self::toKhmerDigits($twoDigitYear);

        if ($responseType === 'LETTER' || empty($suffix)) {
            return "{$seqKh}/{$yearKh} ន.ប.ធ.";
        }

        return "{$seqKh}/{$yearKh} ន.ប.ធ./{$suffix}";
    }

    /**
     * ស្រង់យកលេខរៀង (Sequence number) ចេញពីអត្ថបទលេខឯកសារ (ជាលេខខ្មែរ ឬអារ៉ាប់)
     * គាំទ្រទាំងទម្រង់ ០១៥/២៦ ន.ប.ធ./ន.ក.ទ., 015/26, ឬ លេខ ០១៥/២៦...
     */
    public static function parseSequenceNumber(?string $responseNumber): ?int
    {
        if (empty($responseNumber)) {
            return null;
        }
        $khmerDigits = ['០', '១', '២', '៣', '៤', '៥', '៦', '៧', '៨', '៩'];
        $arabicDigits = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $str = str_replace($khmerDigits, $arabicDigits, trim($responseNumber));

        if (preg_match('/(?:^|[^\d])(\d+)/', $str, $matches)) {
            $num = (int) $matches[1];
            return $num > 0 ? $num : null;
        }
        return null;
    }

    /**
     * ទាញយកអក្សរកាត់ផ្លូវការរបស់អង្គភាពចេញលិខិត
     */
    public static function getUnitAbbr(string $unitType, int $unitId): ?string
    {
        if ($unitType === 'DEPARTMENT') {
            $dept = Department::find($unitId);
            return $dept?->abbreviation_kh;
        } elseif ($unitType === 'WORKING_GROUP') {
            $wg = WorkingGroup::find($unitId);
            return $wg?->abbreviation_kh;
        }
        return null;
    }

    /**
     * កំណត់ក្រុមលេខឯកសារ (Numbering Pool):
     * ១. LETTER (លិខិតផ្លូវការ) => រួមទាំងអង្គភាព (GLOBAL / unit_id = 0) មិនបែងចែកតាមនាយកដ្ឋានឡើយ
     * ២. REPORT & SUBMISSION_NOTE (របាយការណ៍ & កំណត់បង្ហាញ) => ប្រើលេខរួមគ្នា (REPORT_NOTE) តាមអង្គភាព/នាយកដ្ឋាន
     */
    public static function resolveNumberingPool(string $responseType, string $unitType = 'DEPARTMENT', int $unitId = 1): array
    {
        $normalizedType = strtoupper(trim($responseType ?: 'REPORT'));

        if ($normalizedType === 'LETTER') {
            return [
                'is_global' => true,
                'counter_unit_type' => 'GLOBAL',
                'counter_unit_id' => 0,
                'counter_response_type' => 'LETTER',
                'query_response_types' => ['LETTER'],
            ];
        }

        return [
            'is_global' => false,
            'counter_unit_type' => strtoupper(trim($unitType ?: 'DEPARTMENT')),
            'counter_unit_id' => $unitId,
            'counter_response_type' => 'REPORT_NOTE',
            'query_response_types' => ['REPORT', 'SUBMISSION_NOTE'],
        ];
    }

    /**
     * ទាញយកព័ត៌មានលេខឯកសារធំចុងក្រោយគេ (Latest Highest Number) និងលេខបន្ទាប់ (+១)
     * - REPORT & SUBMISSION_NOTE: លេខរួមគ្នាតាមអង្គភាព + ឆ្នាំ
     * - LETTER: លេខរួមទូទាំងអង្គភាព (មិនបែងចែកតាមនាយកដ្ឋាន) + ឆ្នាំ
     * (អនុញ្ញាតឱ្យមានលេខស្ទួនគ្នាបានដដែល)
     */
    public static function getLatestNumberInfo(
        ?User $user = null,
        string $responseType = 'REPORT',
        string $unitType = 'DEPARTMENT',
        ?int $unitId = null,
        ?int $year = null
    ): array {
        $normalizedType = strtoupper(trim($responseType ?: 'REPORT'));
        $unitType = strtoupper(trim($unitType ?: 'DEPARTMENT'));
        $unitId = (int) ($unitId ?: ($user?->department_id ?: 1));
        $pool = self::resolveNumberingPool($normalizedType, $unitType, $unitId);
        $abbr = $pool['is_global']
            ? ''
            : (self::getUnitAbbr($unitType, $unitId) ?? ($user?->department?->abbreviation_kh ?? 'ន.ក.ទ.'));
        $year = $year ?: Carbon::now('Asia/Phnom_Penh')->year;

        $baseQuery = DB::table('inbound_document_responses')
            ->whereIn('response_type', $pool['query_response_types'])
            ->where('number_year', $year)
            ->whereNotNull('number_seq')
            ->whereNull('deleted_at')
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'CANCELLED');
            });

        if (!$pool['is_global']) {
            $baseQuery->where('issuing_unit_type', $unitType)
                ->where('issuing_unit_id', $unitId);
        }

        $latestRow = (clone $baseQuery)
            ->orderByDesc('number_seq')
            ->orderByDesc('id')
            ->first(['id', 'response_number', 'number_seq', 'response_type']);

        $latestSeq = (int) ($latestRow->number_seq ?? 0);
        $latestNumber = null;
        $latestResponseType = null;
        $duplicateCount = 0;

        if ($latestSeq > 0) {
            $latestResponseType = $latestRow->response_type ?? $normalizedType;
            $latestNumber = !empty($latestRow->response_number)
                ? trim((string) $latestRow->response_number)
                : self::formatNumber($latestSeq, $year, $abbr, $normalizedType);

            $duplicateCount = (int) (clone $baseQuery)
                ->where('number_seq', $latestSeq)
                ->count();
        }

        $nextSeq = $latestSeq + 1;
        $nextNumber = self::formatNumber($nextSeq, $year, $abbr, $normalizedType);

        return [
            'latest_seq' => $latestSeq,
            'latest_number' => $latestNumber,
            'latest_response_type' => $latestResponseType,
            'next_seq' => $nextSeq,
            'next_number' => $nextNumber,
            'duplicate_count' => $duplicateCount,
            'year' => $year,
            'response_type' => $normalizedType,
            'is_global' => $pool['is_global'],
        ];
    }

    /**
     * ទាញយកលេខចុងក្រោយបូក ១ (Next default number) តាមប្រភេទឯកសារ ដោយមិនទាន់កាត់ counter ឡើយ
     */
    public static function peekNextNumber(?User $user = null, string $responseType = 'REPORT', string $unitType = 'DEPARTMENT', ?int $unitId = null): string
    {
        return self::getLatestNumberInfo($user, $responseType, $unitType, $unitId)['next_number'];
    }

    /**
     * គណនា និងធ្វើសមកាលកម្ម counter ឡើងវិញតាម MAX(number_seq) ពិតប្រាកដនៃក្រុមលេខសកម្ម
     * - REPORT & SUBMISSION_NOTE: sync លើ counter (unitType, unitId, year, 'REPORT_NOTE')
     * - LETTER: sync លើ counter ('GLOBAL', 0, year, 'LETTER')
     */
    public static function resyncCounter(string $unitType, int $unitId, int $year, string $responseType): int
    {
        $pool = self::resolveNumberingPool($responseType, $unitType, $unitId);

        $query = DB::table('inbound_document_responses')
            ->whereIn('response_type', $pool['query_response_types'])
            ->where('number_year', $year)
            ->whereNull('deleted_at')
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'CANCELLED');
            });

        if (!$pool['is_global']) {
            $query->where('issuing_unit_type', $pool['counter_unit_type'])
                ->where('issuing_unit_id', $pool['counter_unit_id']);
        }

        $maxRemaining = (int) $query->max('number_seq');

        DB::table('document_number_counters')->insertOrIgnore([
            'issuing_unit_type' => $pool['counter_unit_type'],
            'issuing_unit_id' => $pool['counter_unit_id'],
            'year' => $year,
            'response_type' => $pool['counter_response_type'],
            'last_number' => $maxRemaining,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        DB::table('document_number_counters')
            ->where('issuing_unit_type', $pool['counter_unit_type'])
            ->where('issuing_unit_id', $pool['counter_unit_id'])
            ->where('year', $year)
            ->where('response_type', $pool['counter_response_type'])
            ->update([
                'last_number' => $maxRemaining,
                'updated_at' => Carbon::now(),
            ]);

        return $maxRemaining;
    }

    /**
     * ធ្វើសមកាលកម្ម counter ជាមួយលេខដែលបានកែ ឬបញ្ចូលដោយដៃ (អនុញ្ញាតឱ្យលេខស្ទួនគ្នាបាន)
     */
    public static function syncCounterWithManualNumber(string $unitType, int $unitId, int $year, string $responseType, int $seq): void
    {
        if ($seq <= 0) return;

        self::resyncCounter($unitType, $unitId, $year, $responseType);
    }

    /**
     * ផ្ទៀងផ្ទាត់ថាតើប្រធាននាយកដ្ឋាន (Level <= 4) បានចុះហត្ថលេខា/អនុម័តរួចហើយឬនៅ
     */
    public static function hasDepartmentDirectorSigned(InboundDocumentResponse $response): bool
    {
        // ប្រសិនបើឆ្លងដល់ដំណាក់កាល LEADERSHIP, DG ឬត្រូវបានអនុម័តដោយ DG
        if (in_array($response->current_stage, ['LEADERSHIP', 'DG'], true) || $response->status === 'APPROVED_BY_DG') {
            return true;
        }

        // ពិនិត្យមើលក្នុងប្រវត្តិអនុម័តថាតើមានអ្នកប្រើប្រាស់ level <= 4 បានចុះហត្ថលេខា/បញ្ជូនដែរឬទេ
        return $response->approvals()
            ->whereHas('user.position', function ($q) {
                $q->where('level', '<=', 4);
            })
            ->exists();
    }

    /**
     * ពិនិត្យសិទ្ធិកែប្រែលេខឯកសារ៖
     * - មុនប្រធាននាយកដ្ឋានចុះហត្ថលេខា៖ មន្ត្រីថ្នាក់ក្រោម ឬអ្នករៀបចំអាចកែប្រែបាន
     * - ក្រោយប្រធាននាយកដ្ឋានចុះហត្ថលេខា៖ ថ្នាក់ក្រោមមិនអាចកែបានទេ មានតែចាប់ពីប្រធាននាយកដ្ឋានឡើងទៅ (Level <= 4) ឬ Admin ទើបអាចកែបាន
     */
    public static function canUserEditDocumentNumber(User $user, InboundDocumentResponse $response): bool
    {
        if ($user->isAdminAccount()) {
            return false;
        }

        $userLevel = $user->position ? (int) $user->position->level : 99;

        // ចាប់ពីប្រធាននាយកដ្ឋានឡើងទៅ (level <= 4) អាចកែបានគ្រប់ពេល
        if ($userLevel <= 4) {
            return true;
        }

        // សម្រាប់ថ្នាក់ក្រោម (level > 4)៖ អាចកែបាន លុះត្រាតែប្រធាននាយកដ្ឋានមិនទាន់បានចុះហត្ថលេខា
        return !self::hasDepartmentDirectorSigned($response);
    }

    /**
     * ផ្ទៀងផ្ទាត់ថាតើអ្នកប្រើប្រាស់ជាប្រធានអង្គភាពចេញលិខិត (Unit Head) ដែរឬទេ
     * - Department: មន្ត្រីក្នុងនាយកដ្ឋាននោះដែលមាន position level 3 (ប្រធាននាយកដ្ឋាន) ឬ 4 (អនុប្រធាននាយកដ្ឋាន/ប្រធានស្តីទី)
     * - Working Group: សមាជិកសកម្មក្នុងក្រុមការងារដែលមាន role = 'LEADER'
     */
    public static function isUnitHead(User $user, InboundDocumentResponse $response): bool
    {
        $unitType = strtoupper($response->issuing_unit_type ?? 'DEPARTMENT');
        $unitId = (int) ($response->issuing_unit_id ?: $response->department_id);

        if ($unitType === 'DEPARTMENT') {
            if ((int) $user->department_id !== $unitId) {
                return false;
            }
            $level = $user->position ? (int) $user->position->level : 99;
            return in_array($level, [3, 4], true);
        }

        if ($unitType === 'WORKING_GROUP') {
            return DB::table('working_group_members')
                ->where('working_group_id', $unitId)
                ->where('user_id', $user->id)
                ->where('role', 'LEADER')
                ->where('status', 'ACTIVE')
                ->whereNull('deleted_at')
                ->exists();
        }

        return false;
    }

    /**
     * ពិនិត្យថាតើការបញ្ជូននេះ គឺបញ្ជូនចេញផុតពីអង្គភាពចេញលិខិត (Leaving Issuing Unit) ដែរឬទេ
     * - Department: បញ្ជូនទៅ DG/Leadership (level <= 2) ឬទៅនាយកដ្ឋានផ្សេង (target dept != issuing dept)
     * - Working Group: បញ្ជូនទៅ DG/Leadership (level <= 2) ឬទៅអ្នកក្រៅក្រុមការងារ (target not active member of WG)
     */
    public static function isLeavingUnit(InboundDocumentResponse $response, ?User $targetReviewer): bool
    {
        if (!$targetReviewer) {
            return false;
        }

        $targetLevel = $targetReviewer->position ? (int) $targetReviewer->position->level : 99;

        // 1. បញ្ជូនទៅថ្នាក់ដឹកនាំ (អគ្គនាយក ឬអគ្គនាយករង level <= 2) គឺចាត់ទុកថាចេញផុតពីអង្គភាព
        if ($targetLevel <= 2) {
            return true;
        }

        $unitType = strtoupper($response->issuing_unit_type ?? 'DEPARTMENT');
        $unitId = (int) ($response->issuing_unit_id ?: $response->department_id);

        if ($unitType === 'DEPARTMENT') {
            // បញ្ជូនទៅកាន់នាយកដ្ឋានផ្សេង (រួមទាំងការបញ្ជូនទៅពិគ្រោះយោបល់ - consultation)
            return (int) $targetReviewer->department_id !== $unitId;
        }

        if ($unitType === 'WORKING_GROUP') {
            // បញ្ជូនទៅកាន់អ្នកដែលមិនមែនជាសមាជិកក្រុមការងារនេះ
            $isTargetInWg = DB::table('working_group_members')
                ->where('working_group_id', $unitId)
                ->where('user_id', $targetReviewer->id)
                ->where('status', 'ACTIVE')
                ->whereNull('deleted_at')
                ->exists();

            return !$isTargetInWg;
        }

        return false;
    }

    /**
     * ចុះលេខឯកសារជាស្វ័យប្រវត្តិ (Single Trigger: Unit Head forwards outside issuing unit)
     * រត់ក្នុង Transaction ជាមួយ Lock ដើម្បីធានា No Gaps & No Duplicates តាម response_type នីមួយៗ
     */
    public static function assign(InboundDocumentResponse $response, User $signer, ?User $targetReviewer): ?string
    {
        // ប្រសិនបើឯកសារធ្លាប់ចុះលេខរួចហើយ មិនចុះឡើងវិញឡើយ (Immutable)
        if ($response->number_seq !== null) {
            return $response->response_number;
        }

        // លក្ខខណ្ឌកេះ (Trigger): ត្រូវតែជា Unit Head ចុះហត្ថលេខា/បញ្ជូន ហើយបញ្ជូនចេញក្រៅអង្គភាព
        if (!self::isUnitHead($signer, $response) || !self::isLeavingUnit($response, $targetReviewer)) {
            return null;
        }

        $unitType = strtoupper($response->issuing_unit_type ?? 'DEPARTMENT');
        $unitId = (int) ($response->issuing_unit_id ?: ($response->department_id ?: 1));
        $responseType = strtoupper($response->response_type ?? 'REPORT');
        $pool = self::resolveNumberingPool($responseType, $unitType, $unitId);

        // ទាញយកអក្សរកាត់ផ្លូវការ (Abbreviation) - លិខិតផ្លូវការ (LETTER) ប្រើលេខរួមទាំងអង្គភាព មិនតម្រូវឱ្យមានអក្សរកាត់នាយកដ្ឋានទេ
        $abbr = $pool['is_global'] ? '' : (self::getUnitAbbr($unitType, $unitId) ?? '');

        if (!$pool['is_global'] && empty($abbr)) {
            abort(422, "អង្គភាពចេញលិខិតមិនទាន់មានអក្សរកាត់ផ្លូវការ (Abbreviation) សម្រាប់ចុះលេខនៅឡើយទេ! សូមទាក់ទង Admin។");
        }

        // ឆ្នាំគិតតាមម៉ោងកម្ពុជា (Asia/Phnom_Penh)
        $year = Carbon::now('Asia/Phnom_Penh')->year;

        // Lazy create counter row if not exists
        DB::table('document_number_counters')->insertOrIgnore([
            'issuing_unit_type' => $pool['counter_unit_type'],
            'issuing_unit_id' => $pool['counter_unit_id'],
            'year' => $year,
            'response_type' => $pool['counter_response_type'],
            'last_number' => 0,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        // Lock counter row for update (Strict Concurrency Lock)
        $counter = DB::table('document_number_counters')
            ->where('issuing_unit_type', $pool['counter_unit_type'])
            ->where('issuing_unit_id', $pool['counter_unit_id'])
            ->where('year', $year)
            ->where('response_type', $pool['counter_response_type'])
            ->lockForUpdate()
            ->first();

        $maxQuery = DB::table('inbound_document_responses')
            ->whereIn('response_type', $pool['query_response_types'])
            ->where('number_year', $year)
            ->whereNull('deleted_at')
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'CANCELLED');
            });

        if (!$pool['is_global']) {
            $maxQuery->where('issuing_unit_type', $unitType)
                ->where('issuing_unit_id', $unitId);
        }

        $maxExisting = (int) $maxQuery->max('number_seq');
        $nextSeq = max((int) ($counter->last_number ?? 0), $maxExisting) + 1;

        DB::table('document_number_counters')
            ->where('id', $counter->id)
            ->update([
                'last_number' => $nextSeq,
                'updated_at' => Carbon::now(),
            ]);

        $fullNumber = self::formatNumber($nextSeq, $year, $abbr, $responseType);

        // Inject number into content HTML placeholder if exists
        $newContent = self::injectNumberIntoContent($response->content, $nextSeq);

        // Snapshot fields on response
        $response->issuing_unit_type = $unitType;
        $response->issuing_unit_id = $unitId;
        $response->number_seq = $nextSeq;
        $response->number_year = $year;
        $response->number_suffix = $pool['is_global'] ? null : $abbr;
        $response->response_number = $fullNumber;
        if ($newContent !== $response->content) {
            $response->content = $newContent;
        }
        $response->save();

        Log::info("Assigned document number {$fullNumber} to response ID {$response->id} by user ID {$signer->id}");

        return $fullNumber;
    }

    /**
     * អាប់ដេតលេខរបាយការណ៍ចូលក្នុង Content HTML
     */
    public static function injectNumberIntoContent(?string $content, int|string $seqNumber): ?string
    {
        if (empty($content)) {
            return $content;
        }

        $paddedSeq = is_numeric($seqNumber) ? sprintf('%03d', (int) $seqNumber) : (string) $seqNumber;
        $khmerPadded = self::toKhmerDigits($paddedSeq);

        // Replace span placeholder <span class="doc-number-input"...>.......</span>
        $patternSpan = '/(<span class="doc-number-input"[^>]*>)([\s\S]*?)(<\/span>)/i';
        if (preg_match($patternSpan, $content)) {
            return preg_replace($patternSpan, '${1}' . $khmerPadded . '${3}', $content);
        }

        // Replace data-sys="doc-number" span
        $patternSys = '/(<span[^>]*data-sys="doc-number"[^>]*>)([\s\S]*?)(<\/span>)/i';
        if (preg_match($patternSys, $content)) {
            return preg_replace($patternSys, '${1}' . $khmerPadded . '${3}', $content);
        }

        // Fallback: លេខ៖ ....... ន.ប.ធ.
        $patternFallback = '/(លេខ៖\s*)([\.\s]+)(\s*ន\.ប\.ធ\.)/u';
        if (preg_match($patternFallback, $content)) {
            return preg_replace($patternFallback, '${1}' . $khmerPadded . ' ${3}', $content);
        }

        return $content;
    }
}
