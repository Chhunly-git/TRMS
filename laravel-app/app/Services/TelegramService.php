<?php

namespace App\Services;

use App\Models\InboundDocument;
use App\Models\InboundDocumentAssignment;
use App\Models\InboundDocumentResponse;
use App\Models\LeaveRequest;
use App\Models\RoomBooking;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TelegramService
{
    protected ?string $token;
    protected ?string $defaultChatId;

    public function __construct()
    {
        $this->token = config('services.telegram.bot_token') ?: env('TELEGRAM_BOT_TOKEN');
        $this->defaultChatId = config('services.telegram.default_chat_id') ?: env('TELEGRAM_DEFAULT_CHAT_ID');
    }

    public function isConfigured(): bool
    {
        return !empty($this->token);
    }

    /**
     * Fetch bot info via getMe (cached 6h) so UI always shows the real bot username.
     */
    public function getBotInfo(): ?array
    {
        if (empty($this->token)) {
            return null;
        }

        $cacheKey = 'telegram_bot_me_' . md5($this->token);
        return Cache::remember($cacheKey, now()->addHours(6), function () {
            try {
                $response = Http::timeout(6)->get("https://api.telegram.org/bot{$this->token}/getMe");
                if ($response->successful() && ($response->json('ok') === true)) {
                    $res = $response->json('result');
                    return [
                        'id' => $res['id'] ?? null,
                        'username' => $res['username'] ?? null,
                        'first_name' => $res['first_name'] ?? 'TRMS Bot',
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('TelegramService::getBotInfo failed: ' . $e->getMessage());
            }
            return null;
        });
    }

    /**
     * Generate a short-lived deep-link token so any user can link Telegram in 1 click.
     */
    public function createLinkToken(User $user): array
    {
        if (empty($this->token)) {
            return [
                'success' => false,
                'message' => 'Telegram Bot Token មិនទាន់ត្រូវបានកំណត់ក្នុងប្រព័ន្ធ (.env) ឡើយ!',
            ];
        }

        $bot = $this->getBotInfo();
        $botUsername = $bot['username'] ?? null;
        if (empty($botUsername)) {
            return [
                'success' => false,
                'message' => 'មិនអាចភ្ជាប់ទៅ Telegram Bot API បានឡើយ! សូមពិនិត្យមើល TELEGRAM_BOT_TOKEN ឬអ៊ីនធឺណិត។',
            ];
        }

        $token = 'u' . $user->id . '_' . Str::lower(Str::random(12));
        $cacheKey = "telegram_link_token:{$token}";
        Cache::put($cacheKey, [
            'user_id' => $user->id,
            'created_at' => now()->timestamp,
        ], now()->addMinutes(15));

        return [
            'success' => true,
            'token' => $token,
            'bot_username' => $botUsername,
            'bot_name' => $bot['first_name'] ?? $botUsername,
            'deep_link' => "https://t.me/{$botUsername}?start=link_{$token}",
            'expires_in' => 900,
        ];
    }

    /**
     * Poll Telegram getUpdates to find "/start link_{token}" and auto-save the user's chat_id.
     */
    public function verifyLinkToken(User $user, string $token): array
    {
        if (empty($this->token)) {
            return [
                'success' => false,
                'linked' => false,
                'message' => 'Telegram Bot Token មិនទាន់ត្រូវបានកំណត់ឡើយ!',
            ];
        }

        $cacheKey = "telegram_link_token:{$token}";
        $cached = Cache::get($cacheKey);
        if (!$cached || (int) ($cached['user_id'] ?? 0) !== (int) $user->id) {
            return [
                'success' => false,
                'linked' => false,
                'expired' => true,
                'message' => 'តំណភ្ជាប់បានផុតកំណត់ហើយ សូមចុចបង្កើតតំណភ្ជាប់ថ្មីម្តងទៀត!',
            ];
        }

        try {
            $response = Http::timeout(8)->get("https://api.telegram.org/bot{$this->token}/getUpdates", [
                'limit' => 100,
                'allowed_updates' => json_encode(['message']),
            ]);

            if (!$response->successful() || $response->json('ok') !== true) {
                $desc = $response->json('description') ?? 'Telegram API Error';
                return [
                    'success' => false,
                    'linked' => false,
                    'message' => "មិនអាចផ្ទៀងផ្ទាត់ជាមួយ Telegram បានឡើយ ({$desc})",
                ];
            }

            $updates = $response->json('result') ?? [];
            $expectedPayload = "link_{$token}";
            $matchedChatId = null;
            $matchedUsername = null;
            $maxUpdateId = null;

            foreach ($updates as $upd) {
                if (isset($upd['update_id'])) {
                    $maxUpdateId = max($maxUpdateId ?? 0, (int) $upd['update_id']);
                }
                $msg = $upd['message'] ?? null;
                if (!$msg || empty($msg['text']) || empty($msg['chat']['id'])) {
                    continue;
                }
                $text = trim((string) $msg['text']);
                if ($text === "/start {$expectedPayload}" || str_starts_with($text, "/start {$expectedPayload} ")) {
                    $matchedChatId = (string) $msg['chat']['id'];
                    $matchedUsername = $msg['from']['username'] ?? ($msg['chat']['username'] ?? null);
                }
            }

            if (!$matchedChatId) {
                return [
                    'success' => true,
                    'linked' => false,
                    'message' => 'កំពុងរង់ចាំលោកអ្នកចុច Start ក្នុង Telegram Bot...',
                ];
            }

            // Save to user profile
            $user->telegram_chat_id = $matchedChatId;
            if (!empty($matchedUsername)) {
                $user->telegram_username = $matchedUsername;
            }
            $user->save();

            Cache::forget($cacheKey);

            // Acknowledge processed updates cleanly so queue stays fresh
            if ($maxUpdateId !== null) {
                try {
                    Http::timeout(4)->get("https://api.telegram.org/bot{$this->token}/getUpdates", [
                        'offset' => $maxUpdateId + 1,
                        'limit' => 1,
                    ]);
                } catch (\Throwable $ignore) {
                }
            }

            $nameKh = $user->name_kh ?: $user->name;
            $now = now()->setTimezone('Asia/Phnom_Penh')->format('d/m/Y H:i');
            $welcome = "✅ <b>ភ្ជាប់គណនី Telegram ទទួលបានជោគជ័យ!</b>\n\n"
                . "👤 <b>គណនី៖</b> " . $this->e($nameKh) . "\n"
                . "🏛 <b>ប្រព័ន្ធ៖</b> ប្រព័ន្ធគ្រប់គ្រងឯកសារ និយ័តករបរធនបាលកិច្ច (TRMS)\n"
                . "📅 <b>កាលបរិច្ឆេទ៖</b> <code>{$now}</code>\n\n"
                . "🔔 ចាប់ពីពេលនេះតទៅ លោកអ្នកនឹងទទួលបានការជូនដំណឹងផ្ទាល់ខ្លួនភ្លាមៗ រាល់ពេលមានឯកសារចូល ឯកសារត្រូវពិនិត្យ ច្បាប់ឈប់សម្រាក ឬការកក់បន្ទប់ប្រជុំ។";
            $this->sendMessage($matchedChatId, $welcome);

            return [
                'success' => true,
                'linked' => true,
                'telegram_chat_id' => $user->telegram_chat_id,
                'telegram_username' => $user->telegram_username,
                'message' => 'ភ្ជាប់គណនី Telegram ដោយស្វ័យប្រវត្តិទទួលបានជោគជ័យ!',
            ];
        } catch (\Throwable $e) {
            Log::warning('TelegramService::verifyLinkToken exception: ' . $e->getMessage());
            return [
                'success' => false,
                'linked' => false,
                'message' => 'មានបញ្ហាបច្ចេកទេសពេលផ្ទៀងផ្ទាត់ជាមួយ Telegram!',
            ];
        }
    }

    /**
     * Safe HTML escape helper for Telegram HTML parse_mode.
     */
    protected function e(?string $value, string $fallback = 'គ្មាន'): string
    {
        $v = trim((string) ($value ?? ''));
        return $v !== '' ? htmlspecialchars($v, ENT_QUOTES, 'UTF-8') : $fallback;
    }

    /**
     * Send generic HTML message to a single Telegram Chat ID.
     */
    public function sendMessage(?string $chatId, string $htmlMessage, ?array $replyMarkup = null): bool
    {
        $targetChatId = $chatId ?: $this->defaultChatId;

        if (empty($this->token)) {
            Log::warning('TelegramService: Telegram bot token is not configured.');
            return false;
        }

        if (empty($targetChatId)) {
            return false;
        }

        try {
            $payload = [
                'chat_id' => $targetChatId,
                'text' => $htmlMessage,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ];

            if ($replyMarkup) {
                $payload['reply_markup'] = json_encode($replyMarkup);
            }

            $response = Http::timeout(6)
                ->post("https://api.telegram.org/bot{$this->token}/sendMessage", $payload);

            if (!$response->successful()) {
                Log::warning('TelegramService: API returned error', [
                    'chat_id' => $targetChatId,
                    'status' => $response->status(),
                    'body' => $response->json(),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('TelegramService: Exception during sendMessage', [
                'chat_id' => $targetChatId,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Send a message to multiple Users with automatic chat_id deduplication.
     */
    public function sendToUsers(iterable $users, string $htmlMessage, bool $includeDefault = false): int
    {
        if (empty($this->token)) {
            return 0;
        }

        $chatIds = [];
        foreach ($users as $user) {
            if (!$user) {
                continue;
            }
            $cid = trim((string) ($user->telegram_chat_id ?? ''));
            if ($cid !== '') {
                $chatIds[$cid] = true;
            }
        }

        if ($includeDefault && !empty($this->defaultChatId)) {
            $chatIds[trim((string) $this->defaultChatId)] = true;
        }

        $sent = 0;
        foreach (array_keys($chatIds) as $cid) {
            if ($this->sendMessage($cid, $htmlMessage)) {
                $sent++;
            }
        }
        return $sent;
    }

    /**
     * Resolve ALL real recipients from InboundDocument assignments (Users, Offices, Departments, Working Groups)
     * plus legacy single-target columns if assignments are empty.
     */
    public function resolveAssignmentRecipients(
        InboundDocument $doc,
        ?array $onlyAssignmentIds = null,
        ?int $excludeUserId = null
    ): Collection {
        $query = InboundDocumentAssignment::where('inbound_document_id', $doc->id);
        if (is_array($onlyAssignmentIds) && count($onlyAssignmentIds) > 0) {
            $query->whereIn('id', $onlyAssignmentIds);
        } else {
            $query->whereNotIn('status', ['COMPLETED']);
        }

        $assignments = $query->with(['user', 'workingGroup'])->get();
        $recipients = collect();

        foreach ($assignments as $a) {
            if ($a->user_id && $a->user) {
                $recipients->push($a->user);
            }
            if ($a->office_id) {
                $officeHeads = User::where('office_id', $a->office_id)
                    ->whereHas('position', fn($q) => $q->whereIn('level', [6, 7, 8]))
                    ->whereNotNull('telegram_chat_id')
                    ->get();
                $recipients = $recipients->merge($officeHeads);
            }
            if ($a->department_id) {
                $deptHeads = User::where('department_id', $a->department_id)
                    ->whereHas('position', fn($q) => $q->whereIn('level', [3, 4, 5]))
                    ->whereNotNull('telegram_chat_id')
                    ->get();
                $recipients = $recipients->merge($deptHeads);
            }
            if ($a->working_group_id && $a->workingGroup) {
                $wgUsers = $a->workingGroup->users()
                    ->wherePivot('status', 'ACTIVE')
                    ->whereNotNull('users.telegram_chat_id')
                    ->get();
                $recipients = $recipients->merge($wgUsers);
            }
        }

        // Legacy fallback when no explicit assignment IDs were requested and assignments yielded no users
        if ($onlyAssignmentIds === null && $assignments->isEmpty()) {
            $doc->loadMissing(['targetUser']);
            if ($doc->targetUser) {
                $recipients->push($doc->targetUser);
            }
            if ($doc->target_type === 'DEPARTMENT' && $doc->target_department_id) {
                $deptHeads = User::where('department_id', $doc->target_department_id)
                    ->whereHas('position', fn($q) => $q->whereIn('level', [3, 4, 5]))
                    ->whereNotNull('telegram_chat_id')
                    ->get();
                $recipients = $recipients->merge($deptHeads);
            } elseif ($doc->target_type === 'OFFICE' && $doc->target_office_id) {
                $officeHeads = User::where('office_id', $doc->target_office_id)
                    ->whereHas('position', fn($q) => $q->whereIn('level', [6, 7, 8]))
                    ->whereNotNull('telegram_chat_id')
                    ->get();
                $recipients = $recipients->merge($officeHeads);
            }
        }

        return $recipients
            ->filter(fn($u) => $u && !empty($u->telegram_chat_id) && ($excludeUserId === null || (int) $u->id !== (int) $excludeUserId))
            ->unique('id')
            ->values();
    }

    /**
     * Test connection by sending a welcome test message.
     */
    public function testConnection(?string $chatId): array
    {
        $targetChatId = $chatId ?: $this->defaultChatId;

        if (empty($this->token)) {
            return [
                'success' => false,
                'message' => 'Telegram Bot Token មិនទាន់ត្រូវបានកំណត់ក្នុងប្រព័ន្ធ (.env) ឡើយ!',
            ];
        }

        if (empty($targetChatId)) {
            return [
                'success' => false,
                'message' => 'សូមបញ្ចូល Telegram Chat ID ជាមុនសិន!',
            ];
        }

        $now = now()->setTimezone('Asia/Phnom_Penh')->format('d/m/Y H:i:s');
        $text = "🔔 <b>ការតភ្ជាប់ Telegram Bot ទទួលបានជោគជ័យ!</b>\n\n"
            . "🏛 <b>ប្រព័ន្ធគ្រប់គ្រងឯកសារ និយ័តករបរធនបាលកិច្ច (TRMS)</b>\n"
            . "📅 កាលបរិច្ឆេទតេស្ត៖ <code>{$now}</code>\n"
            . "✅ លោកអ្នកនឹងទទួលបានការជូនដំណឹងផ្ទាល់ខ្លួនតាមរយៈគណនី Telegram នេះ។";

        $success = $this->sendMessage($targetChatId, $text);

        if ($success) {
            return [
                'success' => true,
                'message' => 'សារសាកល្បងត្រូវបានផ្ញើទៅកាន់ Telegram ដោយជោគជ័យ!',
            ];
        }

        return [
            'success' => false,
            'message' => 'មិនអាចផ្ញើសារបានឡើយ! សូមពិនិត្យមើលថាអ្នកបានចុច Start លើ Bot ក្នុង Telegram រួចរាល់ហើយ ឬនៅ?',
        ];
    }

    // =========================================================================
    // 1. INBOUND DOCUMENTS NOTIFICATIONS
    // =========================================================================

    /**
     * 1.1 ជូនដំណឹងពេលចុះបញ្ជីឯកសារចូលថ្មី (New Inbound Document)
     */
    public function notifyNewInbound(InboundDocument $doc): void
    {
        try {
            $doc->loadMissing(['registeredByUser']);
            $creator = $doc->registeredByUser ? ($doc->registeredByUser->name_kh ?? $doc->registeredByUser->name) : 'មន្ត្រីចុះបញ្ជី';
            $deadlineText = $doc->deadline ? date('d/m/Y', strtotime($doc->deadline)) : 'គ្មាន';
            $urgencyKh = match ($doc->urgency) {
                'URGENT' => '⚠️ បន្ទាន់',
                'VERY_URGENT' => '🚨 បន្ទាន់បំផុត',
                default => 'ធម្មតា',
            };

            $msg = "📥 <b>ឯកសារចូលថ្មី (ចុះបញ្ជីទូទៅ)</b>\n\n"
                . "🔢 <b>លេខចូលទូទៅ៖</b> <code>{$this->e($doc->general_inbound_number)}</code>\n"
                . "🏢 <b>ស្ថាប័នបញ្ជូន៖</b> {$this->e($doc->sender_organization)}\n"
                . "📄 <b>កម្មវត្ថុ៖</b> {$this->e($doc->title)}\n"
                . "⚡ <b>កម្រិតបន្ទាន់៖</b> {$urgencyKh}\n"
                . "⏰ <b>កាលកំណត់ (Deadline)៖</b> <code>{$deadlineText}</code>\n"
                . "👤 <b>ចុះបញ្ជីដោយ៖</b> {$this->e($creator)}\n"
                . "📊 <b>ស្ថានភាព៖</b> " . ($doc->status === 'SUBMITTED_TO_ASSISTANT' ? 'បានបញ្ជូនទៅជំនួយការអគ្គនាយក' : 'ព្រាងនៅកន្លែងទទួល');

            $assistants = User::where(function ($q) {
                $q->whereJsonContains('permissions', 'inbound-documents-assistant')
                    ->orWhere('level', 'ADMIN');
            })->whereNotNull('telegram_chat_id')->get();

            $this->sendToUsers($assistants, $msg, true);
        } catch (\Throwable $e) {
            Log::warning('TelegramService::notifyNewInbound failed: ' . $e->getMessage());
        }
    }

    /**
     * 1.2 ជំនួយការដាក់ជូនឯកឧត្តមអគ្គនាយក (Submitted to DG)
     */
    public function notifySubmittedToDg(InboundDocument $doc): void
    {
        try {
            $doc->loadMissing(['assistant']);
            $assistantName = $doc->assistant ? ($doc->assistant->name_kh ?? $doc->assistant->name) : 'ជំនួយការ';

            $msg = "📝 <b>ឯកសារចូលដាក់ជូនឯកឧត្តមអគ្គនាយកពិនិត្យ</b>\n\n"
                . "👑 <b>លេខចូលអគ្គនាយក៖</b> <code>{$this->e($doc->dg_inbound_number)}</code>\n"
                . "🔢 <b>លេខចូលទូទៅ៖</b> <code>{$this->e($doc->general_inbound_number)}</code>\n"
                . "🏢 <b>ស្ថាប័នបញ្ជូន៖</b> {$this->e($doc->sender_organization)}\n"
                . "📄 <b>កម្មវត្ថុ៖</b> {$this->e($doc->title)}\n"
                . "📅 <b>កាលបរិច្ឆេទទទួល៖</b> " . date('d/m/Y', strtotime($doc->dg_received_date ?? now())) . "\n"
                . "👤 <b>ជំនួយការដាក់ជូន៖</b> {$this->e($assistantName)}";

            $dgUsers = User::whereHas('position', fn($q) => $q->where('level', 1))
                ->whereNotNull('telegram_chat_id')
                ->get();

            $this->sendToUsers($dgUsers, $msg, true);
        } catch (\Throwable $e) {
            Log::warning('TelegramService::notifySubmittedToDg failed: ' . $e->getMessage());
        }
    }

    /**
     * 1.3 ជំនួយការ Scan ចំណារ និងចែកចាយ (Dispatched after DG annotation — supports ALL Multi-Assignments!)
     */
    public function notifyDispatched(InboundDocument $doc, ?array $assignmentIds = null): void
    {
        try {
            $doc->loadMissing(['targetDepartment', 'targetOffice', 'targetUser', 'assignments.department', 'assignments.office', 'assignments.user', 'assignments.workingGroup']);

            $labels = [];
            foreach ($doc->assignments as $a) {
                if ($assignmentIds !== null && !in_array($a->id, $assignmentIds, true)) {
                    continue;
                }
                if (!empty($a->target_label_kh)) {
                    $labels[] = $a->target_label_kh;
                }
            }
            if (empty($labels)) {
                if ($doc->target_type === 'OFFICER' && $doc->targetUser) {
                    $labels[] = 'មន្ត្រី៖ ' . ($doc->targetUser->name_kh ?? $doc->targetUser->name);
                } elseif ($doc->target_type === 'OFFICE' && $doc->targetOffice) {
                    $labels[] = 'ការិយាល័យ៖ ' . $doc->targetOffice->name_kh;
                } elseif ($doc->target_type === 'DEPARTMENT' && $doc->targetDepartment) {
                    $labels[] = 'នាយកដ្ឋាន៖ ' . $doc->targetDepartment->name_kh;
                }
            }
            $targetDesc = !empty($labels) ? implode(', ', array_unique($labels)) : 'មិនទាន់បញ្ជាក់';

            $responseReqKh = $doc->is_response_required ? '🔴 <b>តម្រូវឱ្យឆ្លើយតប</b>' : '🟢 <b>សម្រាប់ជ្រាប</b>';
            $deadlineText = $doc->deadline ? date('d/m/Y', strtotime($doc->deadline)) : 'គ្មាន';

            $msg = "📋 <b>ឯកសារចូលថ្មីត្រូវបានចែកចាយមកលោកអ្នក</b>\n\n"
                . "👑 <b>លេខចូលអគ្គនាយក៖</b> <code>{$this->e($doc->dg_inbound_number ?: $doc->general_inbound_number)}</code>\n"
                . "🏢 <b>ប្រភព៖</b> {$this->e($doc->sender_organization)}\n"
                . "📄 <b>កម្មវត្ថុ៖</b> {$this->e($doc->title)}\n"
                . "✍️ <b>ចំណារអគ្គនាយក៖</b> <i>«{$this->e($doc->dg_annotation)}»</i>\n"
                . "📌 <b>ប្រភេទចំណារ៖</b> {$responseReqKh}\n"
                . "⏰ <b>កាលកំណត់ (Deadline)៖</b> <code>{$deadlineText}</code>\n"
                . "🎯 <b>ចែកចាយទៅកាន់៖</b> <b>{$this->e($targetDesc)}</b>";

            $recipients = $this->resolveAssignmentRecipients($doc, $assignmentIds);
            $this->sendToUsers($recipients, $msg, true);
        } catch (\Throwable $e) {
            Log::warning('TelegramService::notifyDispatched failed: ' . $e->getMessage());
        }
    }

    /**
     * 1.4 ចាត់ចែង និងបញ្ជូនបន្តតាមឋានានុក្រម (Forwarded Downward — supports ALL Multi-Assignments!)
     */
    public function notifyForwarded(
        InboundDocument $doc,
        User $fromUser,
        string $targetDesc,
        ?string $notes = null,
        ?User $targetUser = null,
        ?array $createdAssignmentIds = null
    ): void {
        try {
            $fromName = $fromUser->name_kh ?? $fromUser->name;
            $docNumber = $doc->dg_inbound_number ?: $doc->general_inbound_number;

            $msg = "🔄 <b>ឯកសារត្រូវបានចាត់ចែងបន្តមកលោកអ្នក</b>\n\n"
                . "🔢 <b>លេខឯកសារ៖</b> <code>{$this->e($docNumber)}</code>\n"
                . "📄 <b>កម្មវត្ថុ៖</b> {$this->e($doc->title)}\n"
                . "👤 <b>ចាត់ចែងដោយ៖</b> {$this->e($fromName)}\n"
                . "🎯 <b>បញ្ជូនបន្តទៅកាន់៖</b> <b>{$this->e($targetDesc)}</b>\n"
                . "💬 <b>ការណែនាំ/ចំណាំ៖</b> <i>«{$this->e($notes)}»</i>";

            $recipients = $this->resolveAssignmentRecipients($doc, $createdAssignmentIds, $fromUser->id);
            if ($targetUser && !empty($targetUser->telegram_chat_id) && (int) $targetUser->id !== (int) $fromUser->id) {
                $recipients->push($targetUser);
            }

            $this->sendToUsers($recipients->unique('id'), $msg, false);
        } catch (\Throwable $e) {
            Log::warning('TelegramService::notifyForwarded failed: ' . $e->getMessage());
        }
    }

    // =========================================================================
    // 2. OUTBOUND DOCUMENTS / RESPONSES NOTIFICATIONS
    // =========================================================================

    protected function formatOutboundMeta(InboundDocumentResponse $response, ?InboundDocument $doc = null): array
    {
        $typeKh = $response->response_type_kh ?? match ($response->response_type) {
            'SUBMISSION_NOTE' => 'កំណត់បង្ហាញ',
            'LETTER' => 'លិខិត',
            default => 'របាយការណ៍',
        };
        $stageKh = $response->stage_kh ?? ($response->current_stage ?? '---');
        $respNumber = $response->response_number ? "<code>{$this->e($response->response_number)}</code>" : '<i>មិនទាន់ចុះលេខ</i>';
        $refDoc = $doc ?? $response->inboundDocument ?? $response->document;
        $refLine = $refDoc
            ? "🔗 <b>ឯកសារចូលយោង៖</b> <code>{$this->e($refDoc->dg_inbound_number ?: $refDoc->general_inbound_number)}</code>\n"
            : '';

        return [$typeKh, $stageKh, $respNumber, $refLine];
    }

    /**
     * 2.1 ដាក់ស្នើឯកសារចេញ/របាយការណ៍/លិខិតឆ្លើយតប ដើម្បីពិនិត្យ
     */
    public function notifyResponseSubmitted(InboundDocumentResponse $response, User $drafter, User $targetApprover): void
    {
        try {
            $response->loadMissing(['inboundDocument']);
            [$typeKh, $stageKh, $respNumber, $refLine] = $this->formatOutboundMeta($response);
            $drafterName = $drafter->name_kh ?? $drafter->name;
            $approverName = $targetApprover->name_kh ?? $targetApprover->name;

            $msg = "📑 <b>មាន{$typeKh}ថ្មីដាក់ជូនលោកអ្នកពិនិត្យ</b>\n\n"
                . "🔢 <b>លេខ{$typeKh}៖</b> {$respNumber}\n"
                . $refLine
                . "📝 <b>កម្មវត្ថុ៖</b> {$this->e($response->title)}\n"
                . "👤 <b>អ្នករៀបចំ៖</b> {$this->e($drafterName)}\n"
                . "🎯 <b>ដាក់ជូនពិនិត្យ៖</b> {$this->e($approverName)}\n"
                . "📊 <b>ដំណាក់កាល៖</b> {$this->e($stageKh)}\n"
                . "📌 <i>សូមចូលក្នុងប្រព័ន្ធ TRMS ដើម្បីពិនិត្យ និងផ្តល់មតិយោបល់។</i>";

            $this->sendToUsers([$targetApprover], $msg, false);
        } catch (\Throwable $e) {
            Log::warning('TelegramService::notifyResponseSubmitted failed: ' . $e->getMessage());
        }
    }

    /**
     * 2.2 ចារឆ្លងបញ្ជូនបន្តឡើងលើ (Response Forwarded to Next Reviewer)
     */
    public function notifyResponseForwarded(InboundDocumentResponse $response, User $sender, User $nextApprover, ?string $comment = null): void
    {
        try {
            $response->loadMissing(['inboundDocument']);
            [$typeKh, $stageKh, $respNumber, $refLine] = $this->formatOutboundMeta($response);
            $senderName = $sender->name_kh ?? $sender->name;
            $nextName = $nextApprover->name_kh ?? $nextApprover->name;

            $msg = "📑 <b>មាន{$typeKh}ត្រូវបានចារឆ្លងបញ្ជូនមកលោកអ្នក</b>\n\n"
                . "🔢 <b>លេខ{$typeKh}៖</b> {$respNumber}\n"
                . $refLine
                . "📝 <b>កម្មវត្ថុ៖</b> {$this->e($response->title)}\n"
                . "👤 <b>បញ្ជូនបន្តដោយ៖</b> {$this->e($senderName)}\n"
                . "🎯 <b>ដាក់ជូនពិនិត្យ៖</b> {$this->e($nextName)}\n"
                . "💬 <b>មតិយោបល់៖</b> <i>«{$this->e($comment)}»</i>\n"
                . "📊 <b>ដំណាក់កាល៖</b> {$this->e($stageKh)}";

            $this->sendToUsers([$nextApprover], $msg, false);
        } catch (\Throwable $e) {
            Log::warning('TelegramService::notifyResponseForwarded failed: ' . $e->getMessage());
        }
    }

    /**
     * 2.3 បញ្ជូនត្រឡប់ទៅកែសម្រួល (Response Returned to Drafter)
     */
    public function notifyResponseReturned(InboundDocumentResponse $response, User $reviewer, User $drafter, ?string $comment = null): void
    {
        try {
            $response->loadMissing(['inboundDocument']);
            [$typeKh, , $respNumber, $refLine] = $this->formatOutboundMeta($response);
            $reviewerName = $reviewer->name_kh ?? $reviewer->name;

            $msg = "⚠️ <b>{$typeKh}ត្រូវបានបញ្ជូនត្រឡប់មកលោកអ្នកដើម្បីកែសម្រួល</b>\n\n"
                . "🔢 <b>លេខ{$typeKh}៖</b> {$respNumber}\n"
                . $refLine
                . "📝 <b>កម្មវត្ថុ៖</b> {$this->e($response->title)}\n"
                . "👤 <b>ពិនិត្យដោយ៖</b> {$this->e($reviewerName)}\n"
                . "💬 <b>មូលហេតុ/ចំណុចកែសម្រួល៖</b> <i>«{$this->e($comment, 'ត្រូវកែសម្រួលបន្ថែម')}»</i>\n"
                . "📌 <b>សូមចូលទៅកែសម្រួល និងដាក់ស្នើឡើងវិញ។</b>";

            $this->sendToUsers([$drafter], $msg, false);
        } catch (\Throwable $e) {
            Log::warning('TelegramService::notifyResponseReturned failed: ' . $e->getMessage());
        }
    }

    /**
     * 2.4 អគ្គនាយកឯកភាពលើឯកសារចេញ/លិខិតឆ្លើយតប (DG Approved — works for BOTH linked & standalone!)
     */
    public function notifyResponseApproved(InboundDocumentResponse $response, User $approver, ?InboundDocument $doc = null): void
    {
        try {
            $response->loadMissing(['draftedByUser', 'inboundDocument']);
            $drafter = $response->draftedByUser;
            [$typeKh, , $respNumber, $refLine] = $this->formatOutboundMeta($response, $doc);
            $approverName = $approver->name_kh ?? $approver->name;

            $msg = "🎉 <b>ឯកឧត្តមអគ្គនាយកបានឯកភាពលើ{$typeKh}របស់លោកអ្នក</b>\n\n"
                . "🔢 <b>លេខ{$typeKh}៖</b> {$respNumber}\n"
                . $refLine
                . "📝 <b>កម្មវត្ថុ៖</b> {$this->e($response->title)}\n"
                . "👑 <b>ឯកភាពដោយ៖</b> {$this->e($approverName)}\n"
                . "✅ <b>ស្ថានភាព៖</b> បានឯកភាព និងបញ្ចប់ដំណើរការពេញលេញ\n"
                . "📅 <b>កាលបរិច្ឆេទឯកភាព៖</b> " . now()->setTimezone('Asia/Phnom_Penh')->format('d/m/Y H:i');

            $this->sendToUsers($drafter ? [$drafter] : [], $msg, true);
        } catch (\Throwable $e) {
            Log::warning('TelegramService::notifyResponseApproved failed: ' . $e->getMessage());
        }
    }

    /**
     * 2.5 ការដាស់តឿនផុតកំណត់ឯកសារចូល (Deadline Alert)
     */
    public function notifyDeadlineAlert(InboundDocument $doc, int $daysRemaining, User $recipient): void
    {
        try {
            $docNumber = $doc->dg_inbound_number ?: $doc->general_inbound_number;
            $deadlineText = $doc->deadline ? date('d/m/Y', strtotime($doc->deadline)) : 'N/A';

            if ($daysRemaining < 0) {
                $absDays = abs($daysRemaining);
                $headline = "🚨 <b>ហួសកាលកំណត់ចំនួន {$absDays} ថ្ងៃ! (Overdue Alert)</b>";
            } elseif ($daysRemaining === 0) {
                $headline = "⚠️ <b>ឯកសារផុតកំណត់នៅថ្ងៃនេះ! (Due Today)</b>";
            } else {
                $headline = "⏳ <b>ឯកសារជិតដល់កាលកំណត់ (នៅសល់ {$daysRemaining} ថ្ងៃ)</b>";
            }

            $msg = "{$headline}\n\n"
                . "🔢 <b>លេខឯកសារ៖</b> <code>{$this->e($docNumber)}</code>\n"
                . "🏢 <b>ប្រភព៖</b> {$this->e($doc->sender_organization)}\n"
                . "📄 <b>កម្មវត្ថុ៖</b> {$this->e($doc->title)}\n"
                . "⏰ <b>កាលកំណត់ (Deadline)៖</b> <code>{$deadlineText}</code>\n"
                . "👤 <b>ទទួលបន្ទុក៖</b> {$this->e($recipient->name_kh ?? $recipient->name)}\n"
                . "📌 <b>សូមមេត្តាពន្លឿនការអនុវត្ត ឬរៀបចំលិខិតឆ្លើយតបឱ្យបានទាន់ពេលវេលា!</b>";

            $this->sendToUsers([$recipient], $msg, false);
        } catch (\Throwable $e) {
            Log::warning('TelegramService::notifyDeadlineAlert failed: ' . $e->getMessage());
        }
    }

    // =========================================================================
    // 3. LEAVE REQUESTS NOTIFICATIONS
    // =========================================================================

    public function notifyLeaveRequestSubmitted(LeaveRequest $leave, User $applicant, User $approver): void
    {
        try {
            $applicantName = $applicant->name_kh ?? $applicant->name;
            $start = $leave->start_date ? $leave->start_date->format('d/m/Y') : '---';
            $end = $leave->end_date ? $leave->end_date->format('d/m/Y') : '---';

            $msg = "🗓 <b>មានសំណើសុំច្បាប់ឈប់សម្រាកថ្មីដាក់ជូនលោកអ្នកពិនិត្យ</b>\n\n"
                . "👤 <b>អ្នកស្នើសុំ៖</b> {$this->e($applicantName)}\n"
                . "📌 <b>ប្រភេទច្បាប់៖</b> {$this->e($leave->leave_type_kh)}\n"
                . "📅 <b>កាលបរិច្ឆេទ៖</b> <code>{$start}</code> ដល់ <code>{$end}</code> ({$leave->duration_days} ថ្ងៃ)\n"
                . "💬 <b>មូលហេតុ៖</b> <i>«{$this->e($leave->reason)}»</i>\n"
                . "📊 <b>សូមចូលប្រព័ន្ធ TRMS ដើម្បីពិនិត្យ និងសម្រេច។</b>";

            $this->sendToUsers([$approver], $msg, false);
        } catch (\Throwable $e) {
            Log::warning('TelegramService::notifyLeaveRequestSubmitted failed: ' . $e->getMessage());
        }
    }

    public function notifyLeaveRequestForwarded(LeaveRequest $leave, User $sender, User $nextApprover, ?string $comment = null): void
    {
        try {
            $leave->loadMissing(['user']);
            $applicantName = $leave->user ? ($leave->user->name_kh ?? $leave->user->name) : 'មន្ត្រី';
            $senderName = $sender->name_kh ?? $sender->name;
            $start = $leave->start_date ? $leave->start_date->format('d/m/Y') : '---';
            $end = $leave->end_date ? $leave->end_date->format('d/m/Y') : '---';

            $msg = "🗓 <b>សំណើច្បាប់ឈប់សម្រាកត្រូវបានបញ្ជូនបន្តមកលោកអ្នក</b>\n\n"
                . "👤 <b>អ្នកស្នើសុំ៖</b> {$this->e($applicantName)}\n"
                . "📌 <b>ប្រភេទច្បាប់៖</b> {$this->e($leave->leave_type_kh)}\n"
                . "📅 <b>កាលបរិច្ឆេទ៖</b> <code>{$start}</code> ដល់ <code>{$end}</code> ({$leave->duration_days} ថ្ងៃ)\n"
                . "➡️ <b>បញ្ជូនបន្តដោយ៖</b> {$this->e($senderName)}\n"
                . "💬 <b>មតិយោបល់៖</b> <i>«{$this->e($comment)}»</i>";

            $this->sendToUsers([$nextApprover], $msg, false);
        } catch (\Throwable $e) {
            Log::warning('TelegramService::notifyLeaveRequestForwarded failed: ' . $e->getMessage());
        }
    }

    public function notifyLeaveRequestDecision(LeaveRequest $leave, User $reviewer, bool $approved, ?string $comment = null): void
    {
        try {
            $leave->loadMissing(['user']);
            if (!$leave->user) {
                return;
            }
            $reviewerName = $reviewer->name_kh ?? $reviewer->name;
            $start = $leave->start_date ? $leave->start_date->format('d/m/Y') : '---';
            $end = $leave->end_date ? $leave->end_date->format('d/m/Y') : '---';
            $header = $approved
                ? "✅ <b>សំណើសុំច្បាប់ឈប់សម្រាករបស់លោកអ្នកត្រូវបានអនុម័ត!</b>"
                : "❌ <b>សំណើសុំច្បាប់ឈប់សម្រាករបស់លោកអ្នកត្រូវបានបដិសេធ</b>";

            $msg = "{$header}\n\n"
                . "📌 <b>ប្រភេទច្បាប់៖</b> {$this->e($leave->leave_type_kh)}\n"
                . "📅 <b>កាលបរិច្ឆេទ៖</b> <code>{$start}</code> ដល់ <code>{$end}</code> ({$leave->duration_days} ថ្ងៃ)\n"
                . "👤 <b>សម្រេចដោយ៖</b> {$this->e($reviewerName)}\n"
                . "💬 <b>កំណត់សម្គាល់៖</b> <i>«{$this->e($comment)}»</i>";

            $this->sendToUsers([$leave->user], $msg, false);
        } catch (\Throwable $e) {
            Log::warning('TelegramService::notifyLeaveRequestDecision failed: ' . $e->getMessage());
        }
    }

    // =========================================================================
    // 4. MEETING ROOM BOOKING NOTIFICATIONS
    // =========================================================================

    public function notifyRoomBookingRequested(RoomBooking $booking, User $requester): void
    {
        try {
            $booking->loadMissing(['preferredRoom.manager', 'room.manager']);
            $room = $booking->room ?? $booking->preferredRoom;
            $roomName = $room ? ($room->name ?? $room->name_kh ?? 'បន្ទប់ប្រជុំ') : 'មិនទាន់កំណត់';
            $reqName = $requester->name_kh ?? $requester->name;
            $dateStr = $booking->booking_date ? $booking->booking_date->format('d/m/Y') : '---';
            $timeRange = $booking->formatted_time_range ?: "{$booking->start_time} - {$booking->end_time}";

            $msg = "🏢 <b>មានសំណើសុំកក់បន្ទប់ប្រជុំថ្មីរង់ចាំការអនុម័ត</b>\n\n"
                . "📝 <b>កម្មវត្ថុប្រជុំ៖</b> {$this->e($booking->title)}\n"
                . "🚪 <b>បន្ទប់ប្រជុំ៖</b> {$this->e($roomName)}\n"
                . "📅 <b>កាលបរិច្ឆេទ៖</b> <code>{$dateStr}</code> ({$this->e($timeRange)})\n"
                . "👤 <b>អ្នកស្នើសុំ៖</b> {$this->e($reqName)}\n"
                . "📌 <i>សូមចូលប្រព័ន្ធ TRMS ដើម្បីពិនិត្យ និងអនុម័តការកក់។</i>";

            $managers = collect();
            if ($room && $room->manager) {
                $managers->push($room->manager);
            }
            $permManagers = User::where(function ($q) {
                $q->whereJsonContains('permissions', 'manage-meeting-rooms')
                    ->orWhere('level', 'ADMIN');
            })->whereNotNull('telegram_chat_id')->get();
            $managers = $managers->merge($permManagers)
                ->filter(fn($u) => (int) $u->id !== (int) $requester->id)
                ->unique('id');

            $this->sendToUsers($managers, $msg, false);
        } catch (\Throwable $e) {
            Log::warning('TelegramService::notifyRoomBookingRequested failed: ' . $e->getMessage());
        }
    }

    public function notifyRoomBookingDecision(RoomBooking $booking, User $reviewer, bool $approved, ?string $note = null): void
    {
        try {
            $booking->loadMissing(['user', 'room', 'preferredRoom']);
            if (!$booking->user) {
                return;
            }
            $room = $booking->room ?? $booking->preferredRoom;
            $roomName = $room ? ($room->name ?? $room->name_kh ?? 'បន្ទប់ប្រជុំ') : 'បន្ទប់ប្រជុំ';
            $reviewerName = $reviewer->name_kh ?? $reviewer->name;
            $dateStr = $booking->booking_date ? $booking->booking_date->format('d/m/Y') : '---';
            $timeRange = $booking->formatted_time_range ?: "{$booking->start_time} - {$booking->end_time}";
            $header = $approved
                ? "✅ <b>ការកក់បន្ទប់ប្រជុំរបស់លោកអ្នកត្រូវបានអនុម័ត!</b>"
                : "❌ <b>ការកក់បន្ទប់ប្រជុំរបស់លោកអ្នកត្រូវបានបដិសេធ</b>";

            $msg = "{$header}\n\n"
                . "📝 <b>កម្មវត្ថុប្រជុំ៖</b> {$this->e($booking->title)}\n"
                . "🚪 <b>បន្ទប់ប្រជុំ៖</b> {$this->e($roomName)}\n"
                . "📅 <b>កាលបរិច្ឆេទ៖</b> <code>{$dateStr}</code> ({$this->e($timeRange)})\n"
                . "👤 <b>សម្រេចដោយ៖</b> {$this->e($reviewerName)}\n"
                . "💬 <b>កំណត់សម្គាល់៖</b> <i>«{$this->e($note)}»</i>";

            $this->sendToUsers([$booking->user], $msg, false);
        } catch (\Throwable $e) {
            Log::warning('TelegramService::notifyRoomBookingDecision failed: ' . $e->getMessage());
        }
    }
}
