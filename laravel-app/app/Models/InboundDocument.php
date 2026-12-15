<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Carbon\Carbon;

class InboundDocument extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'general_inbound_number',
        'general_inbound_seq',
        'general_inbound_year',
        'received_date',
        'received_time',
        'deliverer_name',
        'deliverer_phone',
        'sender_organization',
        'external_reference_number',
        'external_document_date',
        'title',
        'document_type',
        'urgency',
        'confidentiality',
        'receptionist_notes',
        'original_file_path',
        'original_file_name',
        'registered_by',
        'dg_inbound_category',
        'dg_inbound_prefix',
        'dg_inbound_seq',
        'dg_inbound_year',
        'dg_inbound_number',
        'dg_received_date',
        'dg_assistant_id',
        'dg_assistant_notes',
        'dg_annotation',
        'dg_annotated_at',
        'is_response_required',
        'deadline',
        'annotated_file_path',
        'annotated_file_name',
        'dispatched_at',
        'dispatched_by',
        'target_type',
        'target_department_id',
        'target_office_id',
        'target_user_id',
        'dispatch_notes',
        'status',
        'assistant_reviewed_at',
        'assistant_reviewed_by',
        'recalled_at',
        'recalled_by',
        'acknowledged_at',
        'acknowledged_by',
        'completed_at',
        'deleted_by',
        'delete_reason',
    ];

    protected $casts = [
        'received_date' => 'date',
        'external_document_date' => 'date',
        'dg_received_date' => 'date',
        'deadline' => 'date',
        'dg_annotated_at' => 'datetime',
        'dispatched_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'completed_at' => 'datetime',
        'is_response_required' => 'boolean',
        'general_inbound_seq' => 'integer',
        'dg_inbound_seq' => 'integer',
    ];

    protected $appends = [
        'status_kh',
        'simplified_status',
        'simplified_status_kh',
        'document_type_kh',
        'urgency_kh',
        'confidentiality_kh',
        'dg_category_kh',
        'deadline_status',
        'deadline_remaining_kh',
    ];

    public function registeredByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function assistant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dg_assistant_id');
    }

    public function dispatchedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    public function targetDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'target_department_id');
    }

    public function targetOffice(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'target_office_id');
    }

    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function acknowledgedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InboundDocumentMovement::class, 'inbound_document_id')->orderBy('created_at', 'asc');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(InboundDocumentAssignment::class, 'inbound_document_id')
            ->with(['department', 'office', 'user', 'assignedByUser'])
            ->orderBy('id', 'asc');
    }

    public function assistantReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assistant_reviewed_by');
    }

    public function recalledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recalled_by');
    }

    public function deletedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function outboundDocuments()
    {
        return $this->belongsToMany(
            OutboundDocument::class,
            'outbound_document_inbound_links',
            'inbound_document_id',
            'outbound_document_id'
        )->withTimestamps();
    }

    public function responses(): HasMany
    {
        return $this->hasMany(InboundDocumentResponse::class, 'inbound_document_id')->orderBy('id', 'desc');
    }

    public function linkedResponses(): BelongsToMany
    {
        return $this->belongsToMany(
            InboundDocumentResponse::class,
            'inbound_document_response_links',
            'inbound_document_id',
            'response_id'
        )->withPivot('order_index')->withTimestamps()->orderBy('inbound_document_responses.id', 'desc');
    }

    public function latestResponse(): HasOne
    {
        return $this->hasOne(InboundDocumentResponse::class, 'inbound_document_id')->latestOfMany();
    }

    /**
     * Single Source of Truth: Scope ឯកសារចូលដែលអ្នកប្រើប្រាស់មានសិទ្ធិមើល
     * ប្រើរួមទាំងក្នុង InboundDocumentController និង OutboundDocumentController
     */
    public function scopeAccessibleByViewer(Builder $query, User $viewer): Builder
    {
        // ពេលធ្វើការជំនួស (Acting): មើលឃើញតែឯកសារដែលកំពុងដំណើរការ មិនឃើញឯកសារបានបញ្ចប់ពីមុនទេ
        if (\App\Services\ActingService::isActingRequest()) {
            $query->whereNotIn('status', ['COMPLETED', 'CANCELLED']);
        }

        $viewer->loadMissing('position');
        $viewerPosLevel = $viewer->position ? (int) $viewer->position->level : 99;
        $isDg = ($viewerPosLevel === 1);
        $isAssistant = $viewer->hasPermission('inbound-documents-assistant');

        // អគ្គនាយក (DG - Level 1) និងជំនួយការអគ្គនាយក អាចមើលឃើញគ្រប់ឯកសារទាំងអស់ដោយស្វ័យប្រវត្តិ
        if ($isDg || $isAssistant) {
            return $query;
        }

        // Check explicit DocumentWorkflowConfig (View Type Group)
        $wfConfig = DocumentWorkflowConfig::where('user_id', $viewer->id)->first();

        if ($wfConfig) {
            // 1. ALL: Full view across all documents in system
            if ($wfConfig->view_type === 'ALL') {
                return $query;
            }

            // 2. SELF_ONLY: Only documents assigned, drafted, registered, or acknowledged by the user
            if ($wfConfig->view_type === 'SELF_ONLY') {
                return $query->where(function ($q) use ($viewer) {
                    $q->where('target_user_id', $viewer->id)
                      ->orWhere('registered_by', $viewer->id)
                      ->orWhere('acknowledged_by', $viewer->id)
                      ->orWhereHas('assignments', fn($aq) => $aq->where('user_id', $viewer->id))
                      ->orWhereHas('responses', fn($rq) => $rq->where('drafted_by', $viewer->id)->orWhere('current_approver_id', $viewer->id))
                      ->orWhereHas('linkedResponses', fn($rq) => $rq->where('drafted_by', $viewer->id)->orWhere('current_approver_id', $viewer->id))
                      ->orWhereHas('movements', fn($mq) => $mq->where('user_id', $viewer->id));
                });
            }

            // 3. DEPARTMENT: Can view all documents within their department
            if ($wfConfig->view_type === 'DEPARTMENT') {
                $deptIds = !empty($wfConfig->view_dept_ids) ? $wfConfig->view_dept_ids : array_filter([$viewer->department_id]);
                return $query->where(function ($q) use ($viewer, $deptIds) {
                    $q->where('target_user_id', $viewer->id)
                      ->orWhere('registered_by', $viewer->id)
                      ->orWhere('acknowledged_by', $viewer->id)
                      ->orWhereHas('assignments', fn($aq) => $aq->where('user_id', $viewer->id))
                      ->orWhereHas('responses', fn($rq) => $rq->where('drafted_by', $viewer->id)->orWhere('current_approver_id', $viewer->id))
                      ->orWhereHas('linkedResponses', fn($rq) => $rq->where('drafted_by', $viewer->id)->orWhere('current_approver_id', $viewer->id))
                      ->orWhereHas('movements', fn($mq) => $mq->where('user_id', $viewer->id));

                    if (!empty($deptIds)) {
                        $q->orWhereIn('target_department_id', $deptIds)
                          ->orWhereHas('assignments', fn($aq) => $aq->whereIn('department_id', $deptIds))
                          ->orWhereHas('targetOffice', fn($oq) => $oq->whereIn('department_id', $deptIds))
                          ->orWhereHas('assignments.office', fn($oq) => $oq->whereIn('department_id', $deptIds))
                          ->orWhereHas('targetUser', fn($uq) => $uq->whereIn('department_id', $deptIds))
                          ->orWhereHas('assignments.user', fn($uq) => $uq->whereIn('department_id', $deptIds))
                          ->orWhereHas('responses', fn($rq) => $rq->whereIn('department_id', $deptIds));
                    }
                });
            }

            // 4. OFFICE: Can view all documents within their office
            if ($wfConfig->view_type === 'OFFICE') {
                $officeIds = !empty($wfConfig->view_office_ids) ? $wfConfig->view_office_ids : array_filter([$viewer->office_id]);
                return $query->where(function ($q) use ($viewer, $officeIds) {
                    $q->where('target_user_id', $viewer->id)
                      ->orWhere('registered_by', $viewer->id)
                      ->orWhere('acknowledged_by', $viewer->id)
                      ->orWhereHas('assignments', fn($aq) => $aq->where('user_id', $viewer->id))
                      ->orWhereHas('responses', fn($rq) => $rq->where('drafted_by', $viewer->id)->orWhere('current_approver_id', $viewer->id))
                      ->orWhereHas('linkedResponses', fn($rq) => $rq->where('drafted_by', $viewer->id)->orWhere('current_approver_id', $viewer->id))
                      ->orWhereHas('movements', fn($mq) => $mq->where('user_id', $viewer->id));

                    if (!empty($officeIds)) {
                        $q->orWhereIn('target_office_id', $officeIds)
                          ->orWhereHas('assignments', fn($aq) => $aq->whereIn('office_id', $officeIds))
                          ->orWhereHas('targetUser', fn($uq) => $uq->whereIn('office_id', $officeIds))
                          ->orWhereHas('assignments.user', fn($uq) => $uq->whereIn('office_id', $officeIds))
                          ->orWhereHas('responses', fn($rq) => $rq->whereIn('office_id', $officeIds));
                    }
                });
            }

            // 5. SUBORDINATES: Can view own documents + own unit-head assignments + subordinates in their unit
            if ($wfConfig->view_type === 'SUBORDINATES') {
                return $query->where(function ($q) use ($viewer, $viewerPosLevel) {
                    $q->where('target_user_id', $viewer->id)
                      ->orWhere('registered_by', $viewer->id)
                      ->orWhere('acknowledged_by', $viewer->id)
                      ->orWhereHas('assignments', fn($aq) => $aq->where('user_id', $viewer->id))
                      ->orWhereHas('responses', fn($rq) => $rq->where('drafted_by', $viewer->id)->orWhere('current_approver_id', $viewer->id))
                      ->orWhereHas('linkedResponses', fn($rq) => $rq->where('drafted_by', $viewer->id)->orWhere('current_approver_id', $viewer->id))
                      ->orWhereHas('movements', fn($mq) => $mq->where('user_id', $viewer->id))
                      ->orWhereHas('targetUser', function ($uq) use ($viewer, $viewerPosLevel) {
                          $uq->where(function ($sq) use ($viewer) {
                              if ($viewer->office_id) $sq->where('office_id', $viewer->office_id);
                              elseif ($viewer->department_id) $sq->where('department_id', $viewer->department_id);
                          })->whereHas('position', fn($pq) => $pq->where('level', '>', $viewerPosLevel));
                      })
                      ->orWhereHas('assignments.user', function ($uq) use ($viewer, $viewerPosLevel) {
                          $uq->where(function ($sq) use ($viewer) {
                              if ($viewer->office_id) $sq->where('office_id', $viewer->office_id);
                              elseif ($viewer->department_id) $sq->where('department_id', $viewer->department_id);
                          })->whereHas('position', fn($pq) => $pq->where('level', '>', $viewerPosLevel));
                      });

                    // ប្រធានការិយាល័យ (L6) / ប្រធានស្តីទីការិយាល័យ (L7) ត្រូវមើលឃើញឯកសារដែលចំណារចូលការិយាល័យរបស់ខ្លួន
                    if (in_array($viewerPosLevel, [6, 7], true) && !empty($viewer->office_id)) {
                        $q->orWhere('target_office_id', $viewer->office_id)
                          ->orWhereHas('assignments', fn($aq) => $aq->where('target_type', 'OFFICE')->where('office_id', $viewer->office_id));
                    }

                    // ថ្នាក់ដឹកនាំនាយកដ្ឋាន (L<=5) ត្រូវមើលឃើញឯកសារដែលចំណារចូលនាយកដ្ឋាន ឬការិយាល័យក្រោមឱវាទខ្លួន
                    if ($viewerPosLevel <= 5 && !empty($viewer->department_id)) {
                        $q->orWhere('target_department_id', $viewer->department_id)
                          ->orWhereHas('assignments', fn($aq) => $aq->where('target_type', 'DEPARTMENT')->where('department_id', $viewer->department_id))
                          ->orWhereHas('targetOffice', fn($oq) => $oq->where('department_id', $viewer->department_id))
                          ->orWhereHas('assignments.office', fn($oq) => $oq->where('department_id', $viewer->department_id));
                    }
                });
            }

            // 6. CUSTOM: Can view specific departments, offices, users, or working groups selected by admin
            if ($wfConfig->view_type === 'CUSTOM') {
                $customDeptIds = $wfConfig->view_dept_ids ?: [];
                $customOfficeIds = $wfConfig->view_office_ids ?: [];
                $customUserIds = $wfConfig->view_user_ids ?: [];
                $customWgIds = $wfConfig->view_working_group_ids ?: [];

                return $query->where(function ($q) use ($viewer, $customDeptIds, $customOfficeIds, $customUserIds, $customWgIds) {
                    $q->where('target_user_id', $viewer->id)
                      ->orWhere('registered_by', $viewer->id)
                      ->orWhere('acknowledged_by', $viewer->id)
                      ->orWhereHas('assignments', fn($aq) => $aq->where('user_id', $viewer->id))
                      ->orWhereHas('responses', fn($rq) => $rq->where('drafted_by', $viewer->id)->orWhere('current_approver_id', $viewer->id))
                      ->orWhereHas('linkedResponses', fn($rq) => $rq->where('drafted_by', $viewer->id)->orWhere('current_approver_id', $viewer->id))
                      ->orWhereHas('movements', fn($mq) => $mq->where('user_id', $viewer->id));

                    if (!empty($customDeptIds)) {
                        $q->orWhereIn('target_department_id', $customDeptIds)
                          ->orWhereHas('assignments', fn($aq) => $aq->whereIn('department_id', $customDeptIds));
                    }
                    if (!empty($customOfficeIds)) {
                        $q->orWhereIn('target_office_id', $customOfficeIds)
                          ->orWhereHas('assignments', fn($aq) => $aq->whereIn('office_id', $customOfficeIds));
                    }
                    if (!empty($customUserIds)) {
                        $q->orWhereIn('target_user_id', $customUserIds)
                          ->orWhereHas('assignments', fn($aq) => $aq->whereIn('user_id', $customUserIds));
                    }
                    if (!empty($customWgIds)) {
                        $q->orWhereHas('assignments', fn($aq) => $aq->whereIn('working_group_id', $customWgIds));
                    }
                });
            }
        }

        // Default hierarchy when no explicit DocumentWorkflowConfig exists
        $isReceptionist = $viewer->hasPermission('inbound-documents-receptionist');
        $isDeptDirector = ($viewerPosLevel <= 5) && !empty($viewer->department_id);
        $isOfficeLeadership = ($viewerPosLevel <= 8) && !empty($viewer->office_id);

        $userWgIds = WorkingGroupMember::where('user_id', $viewer->id)
            ->where('status', 'ACTIVE')
            ->pluck('working_group_id')
            ->toArray();

        return $query->where(function ($q) use ($viewer, $isReceptionist, $isDeptDirector, $isOfficeLeadership, $userWgIds) {
            if ($isReceptionist) {
                $q->orWhere('registered_by', $viewer->id)
                  ->orWhere('status', 'RECEPTION_DRAFT');
            }

            // Documents specifically assigned / forwarded to this user
            $q->orWhere('target_user_id', $viewer->id)
              ->orWhereHas('assignments', fn($aq) => $aq->where('user_id', $viewer->id))
              ->orWhere('registered_by', $viewer->id)
              ->orWhere('acknowledged_by', $viewer->id)
              ->orWhereHas('responses', function ($rq) use ($viewer) {
                  $rq->where('drafted_by', $viewer->id)
                     ->orWhere('current_approver_id', $viewer->id)
                     ->orWhereHas('approvals', fn($aq) => $aq->where('user_id', $viewer->id));
              })
              ->orWhereHas('linkedResponses', function ($rq) use ($viewer) {
                  $rq->where('drafted_by', $viewer->id)
                     ->orWhere('current_approver_id', $viewer->id)
                     ->orWhereHas('approvals', fn($aq) => $aq->where('user_id', $viewer->id));
              })
              ->orWhereHas('movements', fn($mq) => $mq->where('user_id', $viewer->id));

            // Active Working Group member
            if (!empty($userWgIds)) {
                $q->orWhereHas('assignments', fn($aq) => $aq->whereIn('working_group_id', $userWgIds));
            }

            // Department Leadership (Level 3-5)
            if ($isDeptDirector) {
                $q->orWhere(function ($dq) use ($viewer) {
                    $dq->whereIn('status', ['DISPATCHED', 'IN_RESPONSE_PROGRESS', 'SUBMITTED_TO_DG', 'COMPLETED'])
                       ->where(function ($subDq) use ($viewer) {
                           $subDq->where('target_department_id', $viewer->department_id)
                                 ->orWhereHas('assignments', fn($aq) => $aq->where('department_id', $viewer->department_id))
                                 ->orWhereHas('targetOffice', fn($oq) => $oq->where('department_id', $viewer->department_id))
                                 ->orWhereHas('assignments.office', fn($oq) => $oq->where('department_id', $viewer->department_id))
                                 ->orWhereHas('targetUser', fn($uq) => $uq->where('department_id', $viewer->department_id))
                                 ->orWhereHas('assignments.user', fn($uq) => $uq->where('department_id', $viewer->department_id))
                                 ->orWhereHas('responses', fn($rq) => $rq->where('department_id', $viewer->department_id));
                       });
                });
            }

            // Office Leadership (Level 6-8)
            if ($isOfficeLeadership) {
                $q->orWhere(function ($oq) use ($viewer) {
                    $oq->whereIn('status', ['DISPATCHED', 'IN_RESPONSE_PROGRESS', 'COMPLETED'])
                       ->where(function ($subOq) use ($viewer) {
                           $subOq->where('target_office_id', $viewer->office_id)
                                 ->orWhereHas('assignments', fn($aq) => $aq->where('office_id', $viewer->office_id))
                                 ->orWhereHas('targetUser', fn($uq) => $uq->where('office_id', $viewer->office_id))
                                 ->orWhereHas('assignments.user', fn($uq) => $uq->where('office_id', $viewer->office_id))
                                 ->orWhereHas('responses', fn($rq) => $rq->where('office_id', $viewer->office_id));
                       });
                });
            }
        });
    }

    // Accessors for Khmer presentation
    protected function simplifiedStatus(): Attribute
    {
        return Attribute::make(
            get: function () {
                if (in_array($this->status, ['RECEPTION_DRAFT', 'SUBMITTED_TO_ASSISTANT', 'SUBMITTED_TO_DG'])) {
                    return 'PENDING';
                }
                if (in_array($this->status, ['DG_ANNOTATED', 'DISPATCHED', 'IN_RESPONSE_PROGRESS'])) {
                    return 'DOING';
                }
                if ($this->status === 'COMPLETED') {
                    return 'COMPLETE';
                }
                return 'PENDING';
            }
        );
    }

    protected function simplifiedStatusKh(): Attribute
    {
        return Attribute::make(
            get: function () {
                return match ($this->simplified_status) {
                    'PENDING' => 'Pending (ករណីចូលមកដំបូង)',
                    'DOING' => 'Doing (ករណីបានបញ្ជូនចេញ ឬកំពុងធ្វើ)',
                    'COMPLETE' => 'Complete (ករណីអគ្គនាយកឯកភាព)',
                    default => 'Pending',
                };
            }
        );
    }

    protected function statusKh(): Attribute
    {
        return Attribute::make(
            get: function () {
                return match ($this->status) {
                    'RECEPTION_DRAFT' => 'ទើបកត់ត្រា (មិនទាន់បញ្ជូន)',
                    'SUBMITTED_TO_ASSISTANT' => 'បានបញ្ជូនទៅជំនួយការ',
                    'SUBMITTED_TO_DG' => 'ដាក់ជូនអគ្គនាយក',
                    'DG_ANNOTATED' => 'មានចំណារអគ្គនាយក',
                    'DISPATCHED' => 'បានចែកចាយ',
                    'IN_RESPONSE_PROGRESS' => 'កំពុងរៀបចំឆ្លើយតប',
                    'COMPLETED' => 'បញ្ចប់រួចរាល់',
                    'CANCELLED' => 'បានបោះបង់',
                    default => $this->status ?? 'មិនស្គាល់',
                };
            }
        );
    }

    protected function documentTypeKh(): Attribute
    {
        return Attribute::make(
            get: function () {
                return match ($this->document_type) {
                    'PRAKAS' => 'ប្រកាស',
                    'DECISION' => 'សេចក្តីសម្រេច',
                    'LETTER' => 'លិខិត',
                    'REPORT' => 'របាយការណ៍',
                    'INVITATION' => 'លិខិតអញ្ជើញ',
                    'OTHER' => 'ផ្សេងៗ',
                    default => $this->document_type ?? 'លិខិត',
                };
            }
        );
    }

    protected function urgencyKh(): Attribute
    {
        return Attribute::make(
            get: function () {
                return match ($this->urgency) {
                    'NORMAL' => 'ធម្មតា',
                    'MEDIUM' => 'មធ្យម',
                    'URGENT' => 'បន្ទាន់',
                    'MOST_URGENT' => 'បន្ទាន់បំផុត',
                    default => 'ធម្មតា',
                };
            }
        );
    }

    protected function confidentialityKh(): Attribute
    {
        return Attribute::make(
            get: function () {
                return match ($this->confidentiality) {
                    'NORMAL' => 'ធម្មតា',
                    'CONFIDENTIAL' => 'សម្ងាត់',
                    'TOP_SECRET' => 'សម្ងាត់បំផុត',
                    default => 'ធម្មតា',
                };
            }
        );
    }

    protected function dgCategoryKh(): Attribute
    {
        return Attribute::make(
            get: function () {
                return match ($this->dg_inbound_category) {
                    'COMPANY' => 'ក្រុមហ៊ុន (AA)',
                    'MEF' => 'ក្រសួងសេដ្ឋកិច្ច (E)',
                    'FSA_REGULATOR' => 'អ.ស.ហ. និងនិយ័តករ (NF)',
                    'DEPT_GENERAL_AFFAIRS' => 'នាយកដ្ឋានកិច្ចការទូទៅ (A)',
                    'DEPT_REGISTRATION' => 'នាយកដ្ឋានចុះបញ្ជី (R)',
                    'DEPT_RESEARCH' => 'នាយកដ្ឋានស្រាវជ្រាវ (T)',
                    'DEPT_LEGAL' => 'នាយកដ្ឋានគតិយុត្ត (L)',
                    'PROJECT_ACSEP' => 'គម្រោង ACSEP (AS)',
                    default => $this->dg_inbound_category ?? 'ផ្សេងៗ',
                };
            }
        );
    }

    protected function deadlineStatus(): Attribute
    {
        return Attribute::make(
            get: function () {
                if (!$this->deadline) {
                    return 'NO_DEADLINE';
                }
                if ($this->status === 'COMPLETED' || $this->status === 'CANCELLED') {
                    return 'RESOLVED';
                }
                $today = Carbon::today();
                $dl = Carbon::parse($this->deadline)->startOfDay();
                if ($dl->lt($today)) {
                    return 'OVERDUE';
                }
                if ($dl->eq($today)) {
                    return 'TODAY';
                }
                $daysDiff = $today->diffInDays($dl);
                if ($daysDiff <= 3) {
                    return 'DUE_SOON';
                }
                return 'ON_TRACK';
            }
        );
    }

    protected function deadlineRemainingKh(): Attribute
    {
        return Attribute::make(
            get: function () {
                if (!$this->deadline) {
                    return null;
                }
                if ($this->status === 'COMPLETED' || $this->status === 'CANCELLED') {
                    return 'បានបញ្ចប់ទាន់ពេល';
                }
                $today = Carbon::today();
                $dl = Carbon::parse($this->deadline)->startOfDay();
                if ($dl->lt($today)) {
                    $days = $today->diffInDays($dl);
                    return "ហួសកំណត់ {$days} ថ្ងៃ";
                }
                if ($dl->eq($today)) {
                    return 'ផុតកំណត់ថ្ងៃនេះ';
                }
                $days = $today->diffInDays($dl);
                return "នៅសល់ {$days} ថ្ងៃ";
            }
        );
    }
}
