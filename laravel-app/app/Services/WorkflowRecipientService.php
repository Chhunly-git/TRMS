<?php

namespace App\Services;

use App\Models\DocumentWorkflowConfig;
use App\Models\InboundDocumentResponse;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class WorkflowRecipientService
{
    /**
     * Build the Query of allowed recipients for a given user based on DocumentWorkflowConfig
     */
    public static function allowedRecipientsQuery(User $user): Builder
    {
        $viewerPosLevel = $user->position ? (int) $user->position->level : 99;
        $isDg = ($viewerPosLevel <= 1);

        $query = User::officers()->whereNotIn('users.status', ['DISABLED', 'SUSPENDED', 'INACTIVE'])
            ->where('users.id', '!=', $user->id)
            ->leftJoin('positions', 'users.position_id', '=', 'positions.id')
            ->select('users.id', 'users.name', 'users.name_kh', 'users.email', 'users.position_id', 'users.department_id', 'users.office_id', 'users.profile_image')
            ->with(['position:id,title_kh,title_en,level', 'department:id,name_kh', 'office:id,name_kh'])
            ->orderByRaw('COALESCE(positions.level, 999) ASC')
            ->orderBy('users.name_kh', 'ASC');

        if ($isDg) {
            return $query;
        }

        // Universal Outbound Upward Rank Rule:
        // ឯកសារចេញ (ជ្រើសរើសថ្នាក់ដឹកនាំដើម្បីឆ្លងបន្ត) ត្រូវបង្ហាញ និងអនុញ្ញាតផ្ញើតែថ្នាក់លើខ្លួនប៉ុណ្ណោះ (level < viewerPosLevel)
        $config = DocumentWorkflowConfig::where('user_id', $user->id)->first();

        // Exception (consultation): with a CUSTOM config that names other departments, an officer may
        // also send to the same rank in those departments (e.g. director → director of another department).
        $consultDeptIds = ($config && ($config->send_type ?? null) === 'CUSTOM')
            ? array_values(array_diff(array_map('intval', (array) ($config->send_dept_ids ?? [])), [(int) $user->department_id]))
            : [];

        $query->whereNotNull('positions.level')
            ->where(function ($q) use ($viewerPosLevel, $consultDeptIds) {
                $q->where('positions.level', '<', $viewerPosLevel);
                if (!empty($consultDeptIds)) {
                    $q->orWhere(function ($same) use ($viewerPosLevel, $consultDeptIds) {
                        $same->where('positions.level', $viewerPosLevel)
                            ->whereIn('users.department_id', $consultDeptIds);
                    });
                }
            });

        if ($config) {
            $sendType = $config->send_type ?? 'SUBORDINATES';

            if ($sendType === 'ALL') {
                return $query;
            }

            if ($sendType === 'CUSTOM') {
                $query->where(function ($q) use ($config) {
                    $hasCondition = false;
                    if (!empty($config->send_dept_ids)) {
                        $hasCondition = true;
                        $q->orWhereIn('users.department_id', $config->send_dept_ids);
                    }
                    if (!empty($config->send_office_ids)) {
                        $hasCondition = true;
                        $q->orWhereIn('users.office_id', $config->send_office_ids);
                    }
                    if (!empty($config->send_user_ids)) {
                        $hasCondition = true;
                        $q->orWhereIn('users.id', $config->send_user_ids);
                    }
                    if (!empty($config->send_working_group_ids)) {
                        $hasCondition = true;
                        $q->orWhereHas('workingGroups', function ($wgQ) use ($config) {
                            $wgQ->whereIn('working_groups.id', $config->send_working_group_ids);
                        });
                    }
                    if (!$hasCondition) {
                        $q->whereRaw('1 = 0');
                    }
                });
                return $query;
            }

            if ($sendType === 'OFFICE' && $user->office_id) {
                $query->where(function ($q) use ($user, $viewerPosLevel) {
                    $q->where('users.office_id', $user->office_id);
                    // ប្រធាន/ស្តីទីការិយាល័យ (Level <= 7) គ្មានថ្នាក់លើក្នុងការិយាល័យ → អនុញ្ញាតឆ្លងឡើងថ្នាក់ដឹកនាំនាយកដ្ឋាន
                    if ($viewerPosLevel <= 7 && $user->department_id) {
                        $q->orWhere('users.department_id', $user->department_id);
                    }
                });
                return $query;
            }

            if ($sendType === 'DEPARTMENT' && $user->department_id) {
                $query->where(function ($q) use ($user, $viewerPosLevel) {
                    $q->where('users.department_id', $user->department_id);
                    // ថ្នាក់ដឹកនាំនាយកដ្ឋាន (Level <= 5) ត្រូវឆ្លងឡើងអគ្គនាយករង/អគ្គនាយក (Level <= 2)
                    if ($viewerPosLevel <= 5) {
                        $q->orWhere('positions.level', '<=', 2);
                    }
                });
                return $query;
            }
        }

        // Default hierarchy when send_type = SUBORDINATES or no config:
        // Superiors in hierarchy within same dept/office OR top leadership (level <= 2, still strictly < viewerPosLevel)
        $query->where(function ($q) use ($user) {
            $q->where(function ($deptOrOff) use ($user) {
                if ($user->department_id) {
                    $deptOrOff->where('users.department_id', $user->department_id);
                }
                if ($user->office_id) {
                    $deptOrOff->orWhere('users.office_id', $user->office_id);
                }
            })->orWhere('positions.level', '<=', 2);
        });

        return $query;
    }

    /**
     * Get Collection of allowed recipients
     */
    public static function allowedRecipients(User $user): Collection
    {
        return self::allowedRecipientsQuery($user)
            ->get()
            ->filter(fn($u) => (int) $u->id !== (int) $user->id)
            ->values();
    }

    /**
     * Check if a sender can forward/send to target user
     */
    public static function canSendTo(User $sender, User $target): bool
    {
        if ((int) $sender->id === (int) $target->id) {
            return false;
        }

        if ($target->isAdminAccount()) {
            return false;
        }

        $viewerPosLevel = $sender->position ? (int) $sender->position->level : 99;
        $isDg = ($viewerPosLevel <= 1);
        if ($isDg) {
            return true;
        }

        return self::allowedRecipientsQuery($sender)
            ->where('users.id', $target->id)
            ->exists();
    }

    /**
     * Check whether the document has been RETURNED and still lacks a fresh Unit Head FORWARD in the current round.
     */
    public static function needsFreshUnitHeadApprovalInCurrentRound(InboundDocumentResponse $response): bool
    {
        if (!$response->id) {
            return false;
        }

        $latestReturn = $response->approvals()
            ->where('action', 'RETURN')
            ->orderByDesc('id')
            ->first();

        if (!$latestReturn) {
            return false;
        }

        $forwardApprovalsAfterReturn = $response->approvals()
            ->with('user.position')
            ->where('id', '>', $latestReturn->id)
            ->whereIn('action', ['FORWARD', 'SUBMIT'])
            ->get();

        $unitHeadForwardedInCurrentRound = $forwardApprovalsAfterReturn->contains(
            fn($app) => $app->user && DocumentNumberService::isUnitHead($app->user, $response)
        );

        return !$unitHeadForwardedInCurrentRound;
    }

    /**
     * Server-side validation of a document forward
     */
    public static function validateForward(User $sender, User $target, InboundDocumentResponse $response): void
    {
        // 1. Verify target is permitted by workflow config
        if (!self::canSendTo($sender, $target)) {
            abort(403, 'លោកអ្នកមិនមានសិទ្ធិបញ្ជូនឯកសារទៅកាន់បុគ្គលនេះឡើយ (តាមការកំណត់ Workflow Sending Config)!');
        }

        // 2. Restart-from-beginning Starting Stage Guard (Option A):
        // ពេលអ្នកបង្កើតដាក់ស្នើឡើងវិញក្រោយឯកសារត្រូវបាន RETURN ត្រូវឆ្លងចាប់ផ្ដើមពីដំណាក់កាលដំបូងដូចជុំទី ១
        if ($response->id && $response->status === 'RETURNED' && (int) $response->drafted_by === (int) $sender->id) {
            $firstSubmit = $response->approvals()
                ->with('forwardedTo.position')
                ->where('action', 'SUBMIT')
                ->where('user_id', $sender->id)
                ->whereNotNull('forwarded_to_id')
                ->orderBy('id', 'asc')
                ->first();

            $initialTargetLevel = $firstSubmit?->forwardedTo?->position
                ? (int) $firstSubmit->forwardedTo->position->level
                : null;
            $targetLevel = $target->position ? (int) $target->position->level : 99;

            if ($initialTargetLevel !== null && $initialTargetLevel >= 6) {
                $hasActiveOfficeSuperior = self::allowedRecipientsQuery($sender)
                    ->where('positions.level', '>=', 6)
                    ->exists();
                if ($hasActiveOfficeSuperior && $targetLevel < 6) {
                    abort(422, 'ឯកសារកែសម្រួលថ្មីត្រូវឆ្លងសារដើមឡើងវិញតាមលំដាប់ថ្នាក់ (សូមដាក់ស្នើឆ្លងថ្នាក់ការិយាល័យជាមុនសិនដូចជុំទី ១)!');
                }
            } elseif ($initialTargetLevel !== null && $initialTargetLevel >= 3 && $initialTargetLevel <= 5) {
                $hasActiveDeptSuperior = self::allowedRecipientsQuery($sender)
                    ->whereBetween('positions.level', [3, 5])
                    ->exists();
                if ($hasActiveDeptSuperior && $targetLevel < 3) {
                    abort(422, 'ឯកសារកែសម្រួលថ្មីត្រូវឆ្លងសារដើមឡើងវិញតាមលំដាប់ថ្នាក់ (សូមដាក់ស្នើឆ្លងថ្នាក់នាយកដ្ឋានជាមុនសិនដូចជុំទី ១)!');
                }
            }
        }

        // 3. Hard guard: un-numbered document OR returned document in a new round cannot leave its issuing unit
        // unless forwarded by the Unit Head in the current round
        $needsFreshUnitHead = self::needsFreshUnitHeadApprovalInCurrentRound($response);
        if ($response->number_seq === null || $needsFreshUnitHead) {
            $isHead = DocumentNumberService::isUnitHead($sender, $response);
            $isLeaving = DocumentNumberService::isLeavingUnit($response, $target);

            if (!$isHead && $isLeaving) {
                if ($needsFreshUnitHead && $response->number_seq !== null) {
                    abort(422, 'ឯកសារកែសម្រួលថ្មីត្រូវឆ្លងការពិនិត្យ និងចុះហត្ថលេខាពីប្រធានអង្គភាពសារដើមឡើងវិញជាមុនសិន មុននឹងបញ្ជូនចេញក្រៅអង្គភាព!');
                }
                abort(422, 'សេចក្តីព្រាងឯកសារនេះមិនទាន់ត្រូវបានចុះហត្ថលេខាដោយប្រធានអង្គភាពចេញលិខិតនៅឡើយទេ មិនអាចបញ្ជូនចេញក្រៅអង្គភាពបានឡើយ!');
            }
        }
    }
}
