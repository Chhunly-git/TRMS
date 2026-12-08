<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Helpers\KhmerDateHelper;
use App\Models\DocumentWorkflowConfig;
use App\Models\InboundDocument;
use App\Models\InboundDocumentMovement;
use App\Models\InboundDocumentResponse;
use App\Models\InboundDocumentResponseApproval;
use App\Models\InboundDocumentResponseRevision;
use App\Models\ResponseOpinionPlacement;
use App\Models\User;
use App\Services\DocumentNumberService;
use App\Services\DocumentRenderService;
use App\Services\StorageService;
use App\Services\TelegramService;
use App\Services\WorkflowRecipientService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class OutboundDocumentController extends Controller
{
    protected TelegramService $telegram;

    public function __construct(TelegramService $telegram)
    {
        $this->telegram = $telegram;
    }

    /**
     * Helper: សង់ Query ឯកសារចូលដែលអ្នកប្រើប្រាស់មានសិទ្ធិមើលពិតប្រាកដ (រួមទាំង COMPLETED ជាឯកសារយោង)
     */
    protected function buildAccessibleInboundQuery(User $user, ?string $search = null)
    {
        $query = InboundDocument::accessibleByViewer($user)
            ->whereNotIn('status', ['CANCELLED', 'RECEPTION_DRAFT']);

        $search = trim((string) $search);
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('general_inbound_number', 'like', "%{$search}%")
                  ->orWhere('dg_inbound_number', 'like', "%{$search}%")
                  ->orWhere('title', 'like', "%{$search}%")
                  ->orWhere('sender_organization', 'like', "%{$search}%");
            });
        }

        return $query
            ->orderBy('id', 'desc')
            ->select(
                'id',
                'general_inbound_number',
                'dg_inbound_number',
                'title',
                'received_date',
                'sender_organization',
                'status',
                'dg_annotation',
                'original_file_path',
                'original_file_name',
                'annotated_file_path',
                'annotated_file_name'
            );
    }

    /**
     * Helper: ស្រង់ និងផ្ទៀងផ្ទាត់សិទ្ធិមើលលើបញ្ជី ID ឯកសារចូលភ្ជាប់ (គាំទ្រទាំង multi-select និង legacy single ID)
     * ត្រឡប់ null ប្រសិនបើ Request មិនបានផ្ញើ field ទាំង ២ មកទេ
     */
    protected function resolveAndValidateInboundDocIds(Request $request, User $viewer, array $existingLinkedIds = []): ?array
    {
        $hasMulti = $request->has('inbound_document_ids');
        $hasSingle = $request->has('inbound_document_id');

        if (!$hasMulti && !$hasSingle) {
            return null;
        }

        $rawIds = [];
        if ($hasMulti) {
            $val = $request->input('inbound_document_ids');
            if (is_string($val)) {
                $decoded = json_decode($val, true);
                $val = is_array($decoded) ? $decoded : array_filter(explode(',', $val));
            }
            if (is_array($val)) {
                $rawIds = $val;
            }
        } elseif ($hasSingle && $request->filled('inbound_document_id')) {
            $rawIds = [$request->input('inbound_document_id')];
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), fn($id) => $id > 0)));
        if (empty($ids)) {
            return [];
        }

        $existingSet = array_map('intval', $existingLinkedIds);
        $newlyAddedIds = array_values(array_diff($ids, $existingSet));

        if (!empty($newlyAddedIds)) {
            $accessibleCount = InboundDocument::accessibleByViewer($viewer)
                ->whereNotIn('status', ['CANCELLED', 'RECEPTION_DRAFT'])
                ->whereIn('id', $newlyAddedIds)
                ->count();

            if ($accessibleCount !== count($newlyAddedIds)) {
                abort(403, 'លោកអ្នកមិនមានសិទ្ធិភ្ជាប់ឯកសារចូលដែលខ្លួនពុំមានសិទ្ធិមើលឡើយ!');
            }
        }

        return $ids;
    }

    /**
     * Helper: Sync តារាង pivot inbound_document_response_links តាមលំដាប់ order_index
     */
    protected function syncLinkedInboundDocuments(InboundDocumentResponse $response, array $ids): void
    {
        $syncPayload = [];
        foreach (array_values($ids) as $idx => $inboundId) {
            $syncPayload[(int) $inboundId] = ['order_index' => $idx];
        }
        $response->linkedInboundDocuments()->sync($syncPayload);
    }

    /**
     * 1. ជម្រើសសម្រាប់បង្កើតឯកសារចេញ / របាយការណ៍ / កំណត់បង្ហាញ (Options)
     */
    public function options(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        // ឯកសារចូលដែលអ្នកប្រើប្រាស់មានសិទ្ធិមើលពិតប្រាកដ (Single Source of Truth ដូចទំព័រឯកសារចូល)
        $inboundDocs = $this->buildAccessibleInboundQuery($user, $request->input('inbound_search'))
            ->limit(50)
            ->get();

        $recipients = WorkflowRecipientService::allowedRecipients($user);

        // Working groups that this user actively belongs to
        $myWorkingGroups = $user->workingGroups()
            ->wherePivot('status', 'ACTIVE')
            ->select('working_groups.id', 'working_groups.name_kh', 'working_groups.code', 'working_groups.abbreviation_kh')
            ->get();

        $config = DocumentWorkflowConfig::where('user_id', $user->id)->first();

        $departments = \App\Models\Department::select('id', 'name_kh', 'name_en', 'code', 'abbreviation_kh')->get();
        $nextNumbersByDept = [];
        $latestNumbersByDept = [];

        // លិខិតផ្លូវការ (LETTER) ប្រើលេខរួមទាំងអង្គភាព មិនបែងចែកតាមនាយកដ្ឋានទេ
        $globalLetterInfo = DocumentNumberService::getLatestNumberInfo($user, 'LETTER', 'GLOBAL', 0);

        foreach ($departments as $dept) {
            // របាយការណ៍ (REPORT) និង កំណត់បង្ហាញ (SUBMISSION_NOTE) ប្រើលំដាប់លេខរួមគ្នាតាមនាយកដ្ឋាន
            $reportNoteInfo = DocumentNumberService::getLatestNumberInfo($user, 'REPORT', 'DEPARTMENT', $dept->id);

            $latestNumbersByDept[$dept->id] = [
                'REPORT' => $reportNoteInfo,
                'SUBMISSION_NOTE' => $reportNoteInfo,
                'LETTER' => $globalLetterInfo,
            ];
            $nextNumbersByDept[$dept->id] = [
                'REPORT' => $reportNoteInfo['next_number'],
                'SUBMISSION_NOTE' => $reportNoteInfo['next_number'],
                'LETTER' => $globalLetterInfo['next_number'],
            ];
        }

        $defaultDeptId = $user->department_id ?: 1;
        $defaultReportNote = DocumentNumberService::getLatestNumberInfo($user, 'REPORT', 'DEPARTMENT', $defaultDeptId);
        $latestNumbers = $latestNumbersByDept[$defaultDeptId] ?? [
            'REPORT' => $defaultReportNote,
            'SUBMISSION_NOTE' => $defaultReportNote,
            'LETTER' => $globalLetterInfo,
        ];
        $nextNumbers = $nextNumbersByDept[$defaultDeptId] ?? [
            'REPORT' => $latestNumbers['REPORT']['next_number'],
            'SUBMISSION_NOTE' => $latestNumbers['SUBMISSION_NOTE']['next_number'],
            'LETTER' => $globalLetterInfo['next_number'],
        ];

        return response()->json([
            'inbound_documents' => $inboundDocs,
            'recipients' => $recipients,
            'departments' => $departments,
            'my_working_groups' => $myWorkingGroups,
            'my_workflow_config' => $config,
            'my_quick_phrases' => is_array($user->saved_quick_phrases) ? array_values($user->saved_quick_phrases) : [],
            'next_numbers' => $nextNumbers,
            'next_numbers_by_dept' => $nextNumbersByDept,
            'latest_numbers' => $latestNumbers,
            'latest_numbers_by_dept' => $latestNumbersByDept,
            'global_letter_number' => $globalLetterInfo,
        ]);
    }

    /**
     * 1A. ស្វែងរកឯកសារចូលដែលមានសិទ្ធិមើលសម្រាប់ភ្ជាប់ជាឧបសម្ព័ន្ធ (Server-Side Searchable Multi-Select)
     */
    public function inboundOptions(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $search = $request->input('search', '');
        $limit = min(max((int) $request->input('limit', 40), 1), 100);

        $docs = $this->buildAccessibleInboundQuery($user, $search)
            ->limit($limit)
            ->get();

        return response()->json([
            'inbound_documents' => $docs,
        ]);
    }

    /**
     * 1B. ទាញយកឃ្លាគំរូរហ័សផ្ទាល់ខ្លួនរបស់អ្នកប្រើប្រាស់ (Personal Saved Quick Phrases)
     */
    public function getQuickPhrases(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $phrases = is_array($user->saved_quick_phrases) ? array_values($user->saved_quick_phrases) : [];

        return response()->json([
            'phrases' => $phrases,
        ]);
    }

    /**
     * 1C. រក្សាទុកឃ្លាគំរូរហ័សផ្ទាល់ខ្លួនថ្មី (Save Personal Quick Phrase)
     */
    public function saveQuickPhrase(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $validator = Validator::make($request->all(), [
            'phrase' => 'required|string|max:500',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'message' => 'សូមបញ្ចូលខ្លឹមសារឃ្លាគំរូឱ្យបានត្រឹមត្រូវ (អតិបរមា ៥០០ តួអក្សរ)!',
                'errors' => $validator->errors(),
            ], 422);
        }

        $phrase = trim((string) $request->input('phrase'));
        if ($phrase === '') {
            return response()->json(['message' => 'ខ្លឹមសារឃ្លាគំរូមិនអាចទទេបានឡើយ!'], 422);
        }

        $phrases = is_array($user->saved_quick_phrases) ? array_values($user->saved_quick_phrases) : [];

        if (!in_array($phrase, $phrases, true)) {
            if (count($phrases) >= 30) {
                return response()->json(['message' => 'លោកអ្នកអាចរក្សាទុកឃ្លាគំរូផ្ទាល់ខ្លួនបានអតិបរមា ៣០ ឃ្លាប៉ុណ្ណោះ!'], 422);
            }
            $phrases[] = $phrase;
            $user->saved_quick_phrases = $phrases;
            $user->save();
        }

        return response()->json([
            'message' => 'បានរក្សាទុកឃ្លាគំរូរហ័សផ្ទាល់ខ្លួនដោយជោគជ័យ!',
            'phrases' => $phrases,
        ]);
    }

    /**
     * 1D. លុបឃ្លាគំរូរហ័សផ្ទាល់ខ្លួន (Delete Personal Quick Phrase by index)
     */
    public function deleteQuickPhrase($index, Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $idx = (int) $index;
        $phrases = is_array($user->saved_quick_phrases) ? array_values($user->saved_quick_phrases) : [];
        if ($idx < 0 || $idx >= count($phrases)) {
            return response()->json(['message' => 'រកមិនឃើញឃ្លាគំរូនេះឡើយ!'], 404);
        }

        array_splice($phrases, $idx, 1);
        $user->saved_quick_phrases = array_values($phrases);
        $user->save();

        return response()->json([
            'message' => 'បានលុបឃ្លាគំរូរហ័សផ្ទាល់ខ្លួនដោយជោគជ័យ!',
            'phrases' => $user->saved_quick_phrases,
        ]);
    }

    /**
     * 2. បញ្ជីឯកសារចេញ / លិខិតឆ្លើយតប តាម ៣ Tabs (Doing, In Progress, Complete)
     */
    public function index(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $tab = strtolower($request->input('tab', 'all')); // all, doing, in_progress, complete
        $viewerPosLevel = $user->position ? (int) $user->position->level : 99;
        $isDg = ($viewerPosLevel <= 1);

        $baseQuery = InboundDocumentResponse::whereNull('parent_id')->with([
            'inboundDocument:id,general_inbound_number,dg_inbound_number,title,received_date,status,sender_organization,dg_annotation,original_file_path,original_file_name,annotated_file_path,annotated_file_name',
            'linkedInboundDocuments:id,general_inbound_number,dg_inbound_number,title,received_date,status,sender_organization,dg_annotation,original_file_path,original_file_name,annotated_file_path,annotated_file_name',
            'draftedByUser:id,name,name_kh,email,position_id,department_id,office_id,profile_image',
            'draftedByUser.position:id,title_kh,level',
            'draftedByUser.department:id,name_kh',
            'draftedByUser.office:id,name_kh',
            'currentApprover:id,name,name_kh,email,position_id,department_id,office_id,profile_image',
            'currentApprover.position:id,title_kh,level',
            'approvedByUser:id,name,name_kh,profile_image',
            'department:id,name_kh,abbreviation_kh',
            'office:id,name_kh',
            'approvals.user:id,name,name_kh,position_id,profile_image,signature_image',
            'approvals.user.position:id,title_kh,level',
            'approvals.forwardedTo:id,name,name_kh,position_id',
            'approvals.forwardedTo.position:id,title_kh,level',
            'attachedLetters',
            'revisions:id,response_id,user_id,revision_number,revision_type,round_number,file_path,file_name,change_summary,created_at',
            'revisions.user:id,name,name_kh,position_id',
            'revisions.user.position:id,title_kh,level',
        ]);

        $query = clone $baseQuery;

        if ($tab === 'all') {
            // Tab 0: All Accessible Documents (ឯកសារទាំងអស់ដែលខ្លួនមានសិទ្ធិមើល)
            $this->scopeAccessibleByViewer($query, $user);
        } elseif ($tab === 'complete' || $tab === 'completed') {
            // Tab 3: Complete (បានអនុម័តដោយអគ្គនាយក)
            $query->where('status', 'APPROVED_BY_DG');
            $this->scopeAccessibleByViewer($query, $user);
        } elseif ($tab === 'in_progress') {
            // Tab 2: In Progress (កំពុងដំណើរការ/បានឆ្លងបន្ត និងមិនទាន់ចប់ — រួមទាំង RETURNED ដែលអ្នកធ្លាប់ឆ្លងអាចតាមដាន តែមិនស្ថិតលើដៃខ្លួន)
            $query->where(function ($q) use ($user) {
                $q->where(function ($sub) use ($user) {
                    $sub->where('status', 'UNDER_REVIEW')
                        ->where(function ($s2) use ($user) {
                            $s2->whereNull('current_approver_id')
                               ->orWhere('current_approver_id', '!=', $user->id);
                        });
                })->orWhere(function ($sub) use ($user) {
                    $sub->where('status', 'RETURNED')
                        ->where(function ($s2) use ($user) {
                            $s2->where(function ($s3) use ($user) {
                                $s3->whereNotNull('current_approver_id')
                                   ->where('current_approver_id', '!=', $user->id);
                            })->orWhere(function ($s3) use ($user) {
                                $s3->whereNull('current_approver_id')
                                   ->where('drafted_by', '!=', $user->id);
                            });
                        });
                });
            });
            $this->scopeAccessibleByViewer($query, $user);
        } elseif ($tab === 'doing') {
            // Tab 1: Doing (ត្រូវធ្វើ / កំពុងរៀបចំ / ត្រូវពិនិត្យ)
            // 1. Current custodian waiting to review (UNDER_REVIEW) or fix/handle returned doc (RETURNED)
            // 2. Or drafter with DRAFT (or legacy RETURNED with null current_approver_id)
            $query->where(function ($q) use ($user) {
                $q->where(function ($sub) use ($user) {
                    $sub->where('current_approver_id', $user->id)
                        ->whereIn('status', ['UNDER_REVIEW', 'RETURNED']);
                })->orWhere(function ($sub) use ($user) {
                    $sub->where('drafted_by', $user->id)
                        ->where('status', 'DRAFT');
                })->orWhere(function ($sub) use ($user) {
                    $sub->where('drafted_by', $user->id)
                        ->where('status', 'RETURNED')
                        ->whereNull('current_approver_id');
                });
            });
        } else {
            // Default: All Accessible Documents
            $this->scopeAccessibleByViewer($query, $user);
        }

        // Search & Filters
        if ($request->filled('search')) {
            $s = trim($request->input('search'));
            $query->where(function ($q) use ($s) {
                $q->where('title', 'like', "%{$s}%")
                  ->orWhere('response_number', 'like', "%{$s}%")
                  ->orWhere('reference_note', 'like', "%{$s}%")
                  ->orWhere('content', 'like', "%{$s}%")
                  ->orWhereHas('inboundDocument', function ($iq) use ($s) {
                      $iq->where('title', 'like', "%{$s}%")
                         ->orWhere('general_inbound_number', 'like', "%{$s}%")
                         ->orWhere('dg_inbound_number', 'like', "%{$s}%");
                  });
            });
        }

        if ($request->filled('response_type')) {
            $query->where('response_type', $request->input('response_type'));
        }

        if ($request->filled('from_date')) {
            $query->whereDate('created_at', '>=', $request->input('from_date'));
        }
        if ($request->filled('to_date')) {
            $query->whereDate('created_at', '<=', $request->input('to_date'));
        }

        $perPage = (int) $request->input('per_page', 15);
        $docs = $query->orderBy('id', 'desc')->paginate($perPage);

        // Stats calculation respecting Workflow View permissions
        $allCount = $this->scopeAccessibleByViewer(InboundDocumentResponse::whereNull('parent_id'), $user)->count();

        $doingCount = InboundDocumentResponse::whereNull('parent_id')->where(function ($q) use ($user) {
            $q->where(function ($sub) use ($user) {
                $sub->where('current_approver_id', $user->id)->whereIn('status', ['UNDER_REVIEW', 'RETURNED']);
            })->orWhere(function ($sub) use ($user) {
                $sub->where('drafted_by', $user->id)->where('status', 'DRAFT');
            })->orWhere(function ($sub) use ($user) {
                $sub->where('drafted_by', $user->id)->where('status', 'RETURNED')->whereNull('current_approver_id');
            });
        })->count();

        $inProgressQuery = InboundDocumentResponse::whereNull('parent_id')->where(function ($q) use ($user) {
            $q->where(function ($sub) use ($user) {
                $sub->where('status', 'UNDER_REVIEW')
                    ->where(function ($s2) use ($user) {
                        $s2->whereNull('current_approver_id')
                           ->orWhere('current_approver_id', '!=', $user->id);
                    });
            })->orWhere(function ($sub) use ($user) {
                $sub->where('status', 'RETURNED')
                    ->where(function ($s2) use ($user) {
                        $s2->where(function ($s3) use ($user) {
                            $s3->whereNotNull('current_approver_id')
                               ->where('current_approver_id', '!=', $user->id);
                        })->orWhere(function ($s3) use ($user) {
                            $s3->whereNull('current_approver_id')
                               ->where('drafted_by', '!=', $user->id);
                        });
                    });
            });
        });
        $inProgressCount = $this->scopeAccessibleByViewer($inProgressQuery, $user)->count();

        $completeQuery = InboundDocumentResponse::whereNull('parent_id')->where('status', 'APPROVED_BY_DG');
        $completeCount = $this->scopeAccessibleByViewer($completeQuery, $user)->count();

        return response()->json([
            'tab' => $tab,
            'data' => $docs->items(),
            'current_page' => $docs->currentPage(),
            'last_page' => $docs->lastPage(),
            'per_page' => $docs->perPage(),
            'total' => $docs->total(),
            'stats' => [
                'all' => $allCount,
                'doing' => $doingCount,
                'in_progress' => $inProgressCount,
                'complete' => $completeCount,
            ],
        ]);
    }

    /**
     * 3. បង្កើតឯកសារចេញ / របាយការណ៍ / កំណត់បង្ហាញ (Create / Store)
     */
    public function store(Request $request)
    {
        $viewer = $request->user();
        if (!$viewer) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $viewer->loadMissing('position');
        if ($viewer->position && (int) $viewer->position->level === 1) {
            return response()->json([
                'message' => 'គណនីឯកឧត្តមអគ្គនាយកមិនមានតម្រូវការបង្កើតឯកសារចេញទេ!',
            ], 403);
        }

        $isDraft = filter_var($request->input('is_draft', false), FILTER_VALIDATE_BOOLEAN);

        $formatVersionInput = (int) $request->input('format_version', 1);

        $rules = [
            'inbound_document_id' => 'nullable|exists:inbound_documents,id',
            'inbound_document_ids' => 'nullable',
            'response_type' => 'required|in:REPORT,SUBMISSION_NOTE,LETTER',
            'response_number' => 'nullable|string|max:100',
            'format_version' => 'nullable|integer|in:1,2,3',
            'recipient_type' => 'nullable|string|in:INTERNAL,EXTERNAL',
            'recipient_text' => 'nullable|string|max:500',
            'title' => 'required|string|max:500',
            'header_organization' => 'nullable|string|max:255',
            'reference_note' => 'nullable|string',
            'references' => 'nullable|array',
            'closing_phrase_1' => 'nullable|string',
            'closing_phrase_2' => 'nullable|string',
            'body_html' => 'nullable|string',
            'lunar_date_kh' => 'nullable|string|max:255',
            'solar_date_kh' => 'nullable|string|max:255',
            'content' => 'nullable|string',
            'sign_title' => 'nullable|string|max:255',
            'sign_name' => 'nullable|string|max:255',
            'response_file' => $formatVersionInput === 3
                ? 'required|file|mimes:pdf,jpg,jpeg,png|max:51200'
                : 'nullable|file|max:51200',
            'comment' => 'nullable|string',
        ];

        if (!$isDraft) {
            $rules['forwarded_to_id'] = 'required|exists:users,id';
        }

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $linkedInboundIds = $this->resolveAndValidateInboundDocIds($request, $viewer) ?? [];

        $response = DB::transaction(function () use ($request, $viewer, $isDraft, $linkedInboundIds) {
            $filePath = null;
            $fileName = null;
            if ($request->hasFile('response_file')) {
                $file = $request->file('response_file');
                $fileName = $file->getClientOriginalName();
                $filePath = StorageService::store($file, 'inbound_documents/responses');
            }

            $inboundDocId = $linkedInboundIds[0] ?? null;
            $linkedInboundDocs = !empty($linkedInboundIds)
                ? InboundDocument::whereIn('id', $linkedInboundIds)->get()
                : collect();

            $responseType = $request->input('response_type', 'REPORT');
            $responseTypeKh = match ($responseType) {
                'SUBMISSION_NOTE' => 'កំណត់បង្ហាញ',
                'LETTER' => 'លិខិត',
                default => 'របាយការណ៍',
            };

            $departmentId = $request->input('department_id') ? (int) $request->input('department_id') : ($viewer->department_id ?: 1);

            $issuingUnitType = strtoupper($request->input('issuing_unit_type', 'DEPARTMENT'));
            if (!in_array($issuingUnitType, ['DEPARTMENT', 'WORKING_GROUP'], true)) {
                $issuingUnitType = 'DEPARTMENT';
            }

            $issuingUnitId = $departmentId;
            if ($issuingUnitType === 'WORKING_GROUP') {
                $wgId = (int) $request->input('issuing_unit_id');
                $isMember = DB::table('working_group_members')
                    ->where('working_group_id', $wgId)
                    ->where('user_id', $viewer->id)
                    ->where('status', 'ACTIVE')
                    ->whereNull('deleted_at')
                    ->exists();

                if (!$isMember) {
                    abort(403, 'លោកអ្នកមិនមែនជាសមាជិកសកម្មនៃក្រុមការងារនេះឡើយ!');
                }
                $issuingUnitId = $wgId;
            }

            $formatVersion = (int) $request->input('format_version', 1);
            $bodyHtml = $request->input('body_html');
            if ($bodyHtml) {
                $bodyHtml = \App\Services\FileUrlService::normalizeContentForStorage($bodyHtml);
            }

            $responseNumber = $request->filled('response_number') ? trim((string) $request->input('response_number')) : null;
            $numberSeq = null;
            $numberYear = null;
            $numberSuffix = null;
            if ($responseNumber) {
                $parsedSeq = DocumentNumberService::parseSequenceNumber($responseNumber);
                if ($parsedSeq !== null) {
                    $yearKhmer = Carbon::now('Asia/Phnom_Penh')->year;
                    $abbr = strtoupper($responseType) === 'LETTER'
                        ? null
                        : DocumentNumberService::getUnitAbbr($issuingUnitType, $issuingUnitId);
                    $numberSeq = $parsedSeq;
                    $numberYear = $yearKhmer;
                    $numberSuffix = $abbr;
                }
            }

            $createData = [
                'format_version' => $formatVersion,
                'inbound_document_id' => $inboundDocId,
                'response_type' => $responseType,
                'response_number' => $responseNumber,
                'number_seq' => $numberSeq,
                'number_year' => $numberYear,
                'number_suffix' => $numberSuffix,
                'issuing_unit_type' => $issuingUnitType,
                'issuing_unit_id' => $issuingUnitId,
                'recipient_type' => $request->input('recipient_type', 'INTERNAL'),
                'recipient_text' => $request->input('recipient_text') ?: 'ឯកឧត្តមអគ្គនាយក នៃនិយ័តករបរធនបាលកិច្ច',
                'title' => $request->input('title'),
                'header_organization' => $request->input('header_organization') ?: ($viewer->department?->name_kh ?? 'និយ័តករបរធនបាលកិច្ច'),
                'reference_note' => $request->input('reference_note'),
                'references' => $request->input('references'),
                'closing_phrase_1' => $request->input('closing_phrase_1') ?: 'សេចក្តីដូចបានគោរពរាយការណ៍ជូនខាងលើ សូម ឯកឧត្តមអគ្គនាយក មេត្តាពិនិត្យ និងផ្តល់ការណែនាំដ៏ខ្ពង់ខ្ពស់។',
                'closing_phrase_2' => $request->input('closing_phrase_2') ?: 'សូម ឯកឧត្តមអគ្គនាយក មេត្តាទទួលនូវការគោរពដ៏ខ្ពង់ខ្ពស់អំពីខ្ញុំ។',
                'body_html' => $bodyHtml,
                'lunar_date_kh' => $request->input('lunar_date_kh') ?: KhmerDateHelper::getDefaultLunarDateString(),
                'solar_date_kh' => $request->input('solar_date_kh') ?: KhmerDateHelper::toKhmerSolarDate(),
                'content' => $request->input('content'),
                'sign_title' => $request->input('sign_title') ?: ($viewer->position?->title_kh ?? 'មន្ត្រី'),
                'sign_name' => $request->input('sign_name') ?: ($viewer->name_kh ?? $viewer->name),
                'drafted_by' => $viewer->id,
                'department_id' => $departmentId,
                'office_id' => $viewer->office_id,
                'file_path' => $filePath,
                'file_name' => $fileName,
            ];

            $dummyResponse = new InboundDocumentResponse($createData);
            $createData['content_hash'] = $dummyResponse->computeContentHash();

            // If content is empty but structured body_html is provided (for Editor mode only), generate content
            if ($formatVersion !== 3 && empty($createData['content']) && !empty($createData['body_html'])) {
                $createData['content'] = (new DocumentRenderService())->renderHtml($dummyResponse);
            }
            if ($formatVersion === 3) {
                $createData['content'] = null;
                $createData['body_html'] = null;
            }

            if ($isDraft) {
                $createData['status'] = 'DRAFT';
                $createData['current_approver_id'] = $viewer->id;
                $createData['current_stage'] = 'OFFICE';

                $resp = InboundDocumentResponse::create($createData);
                if (!empty($linkedInboundIds)) {
                    $this->syncLinkedInboundDocuments($resp, $linkedInboundIds);
                }

                // Record Revision 1
                \App\Models\InboundDocumentResponseRevision::create([
                    'response_id' => $resp->id,
                    'user_id' => $viewer->id,
                    'revision_number' => 1,
                    'title' => $resp->title,
                    'header_organization' => $resp->header_organization,
                    'reference_note' => $resp->reference_note,
                    'content' => $resp->content,
                    'sign_title' => $resp->sign_title,
                    'sign_name' => $resp->sign_name,
                    'change_summary' => 'បង្កើតសេចក្តីព្រាង (Draft)',
                    'file_path' => $resp->file_path,
                    'file_name' => $resp->file_name,
                    'revision_type' => $resp->file_path ? 'INITIAL' : 'CONTENT_EDIT',
                    'round_number' => 1,
                ]);

                foreach ($linkedInboundDocs as $linkedDoc) {
                    InboundDocumentMovement::create([
                        'inbound_document_id' => $linkedDoc->id,
                        'user_id' => $viewer->id,
                        'action' => 'RESPONSE_DRAFTED',
                        'from_status' => $linkedDoc->status,
                        'to_status' => $linkedDoc->status,
                        'comment' => "បានរក្សាទុកសេចក្តីព្រាង{$responseTypeKh} ៖ {$resp->title}",
                    ]);
                }

                return $resp;
            }

            // Submit Upward Mode
            $targetReviewer = User::with('position')->findOrFail($request->input('forwarded_to_id'));

            // Server-side validation of forward and non-head guard
            $dummyResponse = new InboundDocumentResponse([
                'issuing_unit_type' => $createData['issuing_unit_type'],
                'issuing_unit_id' => $createData['issuing_unit_id'],
                'department_id' => $createData['department_id'],
                'number_seq' => null,
            ]);
            WorkflowRecipientService::validateForward($viewer, $targetReviewer, $dummyResponse);

            $reviewerLevel = $targetReviewer->position ? (int) $targetReviewer->position->level : 99;

            $stage = match (true) {
                $reviewerLevel === 1 => 'DG',
                $reviewerLevel === 2 => 'LEADERSHIP',
                $reviewerLevel <= 5 => 'DEPARTMENT',
                default => 'OFFICE',
            };

            $createData['status'] = 'UNDER_REVIEW';
            $createData['current_approver_id'] = $targetReviewer->id;
            $createData['current_stage'] = $stage;
            $createData['submitted_at'] = Carbon::now();

            $resp = InboundDocumentResponse::create($createData);
            if (!empty($linkedInboundIds)) {
                $this->syncLinkedInboundDocuments($resp, $linkedInboundIds);
            }

            // Record Revision 1
            \App\Models\InboundDocumentResponseRevision::create([
                'response_id' => $resp->id,
                'user_id' => $viewer->id,
                'revision_number' => 1,
                'title' => $resp->title,
                'header_organization' => $resp->header_organization,
                'reference_note' => $resp->reference_note,
                'content' => $resp->content,
                'sign_title' => $resp->sign_title,
                'sign_name' => $resp->sign_name,
                'change_summary' => 'បង្កើត និងដាក់ស្នើដំបូង (Original Submission)',
                'file_path' => $resp->file_path,
                'file_name' => $resp->file_name,
                'revision_type' => $resp->file_path ? 'INITIAL' : 'CONTENT_EDIT',
                'round_number' => 1,
            ]);

            $viewerPosLevel = $viewer->position ? (int) $viewer->position->level : 99;
            $viewerStage = match (true) {
                $viewerPosLevel === 1 => 'DG',
                $viewerPosLevel === 2 => 'LEADERSHIP',
                $viewerPosLevel <= 5 => 'DEPARTMENT',
                default => 'OFFICE',
            };

            InboundDocumentResponseApproval::create([
                'response_id' => $resp->id,
                'user_id' => $viewer->id,
                'action' => 'SUBMIT',
                'stage' => $viewerStage,
                'comment' => $request->input('comment', "បានរៀបចំ និងដាក់ស្នើឆ្លង{$responseTypeKh}"),
                'forwarded_to_id' => $targetReviewer->id,
            ]);

            foreach ($linkedInboundDocs as $linkedDoc) {
                $prevStatus = $linkedDoc->status;
                if (!in_array($prevStatus, ['COMPLETED', 'CANCELLED'], true)) {
                    $linkedDoc->update([
                        'status' => 'IN_RESPONSE_PROGRESS',
                        'is_response_required' => true,
                    ]);
                }

                InboundDocumentMovement::create([
                    'inbound_document_id' => $linkedDoc->id,
                    'user_id' => $viewer->id,
                    'action' => 'RESPONSE_SUBMITTED',
                    'from_status' => $prevStatus,
                    'to_status' => $linkedDoc->status,
                    'comment' => "បានដាក់ស្នើ{$responseTypeKh} ៖ {$resp->title} ទៅកាន់ " . ($targetReviewer->name_kh ?? $targetReviewer->name),
                ]);
            }

            // Telegram Notification
            $this->telegram->notifyResponseSubmitted($resp, $viewer, $targetReviewer);

            $attInput = $request->input('attached_letters');
            if (is_string($attInput)) {
                $attInput = json_decode($attInput, true);
            }
            if (is_array($attInput)) {
                $this->syncAttachedLetters($resp, $attInput, $viewer);
            }

            return $resp;
        });

        // ធ្វើសមកាលកម្ម counter តាមលេខធំចុងក្រោយគេពិតប្រាកដក្រោយរក្សាទុកជោគជ័យ
        if ($response->number_seq !== null) {
            DocumentNumberService::resyncCounter(
                $response->issuing_unit_type ?? 'DEPARTMENT',
                (int) ($response->issuing_unit_id ?: ($response->department_id ?: 1)),
                (int) ($response->number_year ?: Carbon::now('Asia/Phnom_Penh')->year),
                $response->response_type ?? 'REPORT'
            );
        }

        return response()->json([
            'message' => $isDraft ? 'បានរក្សាទុកសេចក្តីព្រាងដោយជោគជ័យ!' : 'បានដាក់ស្នើឆ្លងលិខិតទៅកាន់ថ្នាក់ដឹកនាំដោយជោគជ័យ!',
            'data' => $response->load(['draftedByUser', 'currentApprover', 'inboundDocument', 'linkedInboundDocuments']),
        ]);
    }

    /**
     * 4. មើលព័ត៌មានលម្អិតឯកសារចេញ (Show Detail)
     */
    public function show($id, Request $request)
    {
        $viewer = $request->user();
        if (!$viewer) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        // Enforce Workflow View permissions
        $checkQuery = InboundDocumentResponse::where('id', $id);
        $this->scopeAccessibleByViewer($checkQuery, $viewer);
        if (!$checkQuery->exists()) {
            return response()->json(['message' => 'លោកអ្នកមិនមានសិទ្ធិមើលឯកសារនេះឡើយ ស្របតាមការកំណត់ Workflow មើលឯកសារ!'], 403);
        }

        $response = InboundDocumentResponse::with([
            'inboundDocument:id,general_inbound_number,dg_inbound_number,title,received_date,status,sender_organization,dg_annotation,original_file_path,original_file_name,annotated_file_path,annotated_file_name',
            'linkedInboundDocuments:id,general_inbound_number,dg_inbound_number,title,received_date,status,sender_organization,dg_annotation,original_file_path,original_file_name,annotated_file_path,annotated_file_name',
            'draftedByUser:id,name,name_kh,email,position_id,department_id,office_id,profile_image',
            'draftedByUser.position:id,title_kh,level',
            'draftedByUser.department:id,name_kh',
            'draftedByUser.office:id,name_kh',
            'currentApprover:id,name,name_kh,email,position_id,department_id,office_id,profile_image',
            'currentApprover.position:id,title_kh,level',
            'approvedByUser:id,name,name_kh,position_id,profile_image',
            'approvedByUser.position:id,title_kh,level',
            'department:id,name_kh,abbreviation_kh',
            'office:id,name_kh',
            'approvals.user:id,name,name_kh,position_id,profile_image,signature_image',
            'approvals.user.position:id,title_kh,level',
            'approvals.forwardedTo:id,name,name_kh,position_id',
            'approvals.forwardedTo.position:id,title_kh,level',
            'attachedLetters',
            'revisions.user:id,name,name_kh,position_id',
            'revisions.user.position:id,title_kh,level',
        ])->findOrFail($id);

        // Auto-seed Revision 1 if missing for backwards compatibility
        if ($response->revisions->isEmpty()) {
            \App\Models\InboundDocumentResponseRevision::create([
                'response_id' => $response->id,
                'user_id' => $response->drafted_by,
                'revision_number' => 1,
                'title' => $response->title,
                'header_organization' => $response->header_organization,
                'reference_note' => $response->reference_note,
                'content' => $response->content,
                'sign_title' => $response->sign_title,
                'sign_name' => $response->sign_name,
                'change_summary' => 'បង្កើតសេចក្តីព្រាងដើម (Original Draft)',
                'file_path' => $response->file_path,
                'file_name' => $response->file_name,
                'revision_type' => $response->file_path ? 'INITIAL' : 'CONTENT_EDIT',
                'round_number' => 1,
                'created_at' => $response->created_at,
            ]);
            $response->load(['revisions.user:id,name,name_kh,position_id', 'revisions.user.position:id,title_kh,level']);
        }

        $renderService = new DocumentRenderService();
        $responseArray = $response->toArray();
        $responseArray['rendered_html'] = $renderService->renderHtml($response);
        $responseArray['opinion_slots'] = $renderService->getOpinionsData($response);
        $responseArray['has_director_signed'] = DocumentNumberService::hasDepartmentDirectorSigned($response);
        $responseArray['can_edit_number'] = DocumentNumberService::canUserEditDocumentNumber($viewer, $response);

        return response()->json(['data' => $responseArray]);
    }

    /**
     * 5. កែប្រែសេចក្តីព្រាង ឬលិខិតដែលរុញត្រឡប់ (Update Draft / Returned / Approver Edit)
     */
    public function update($id, Request $request)
    {
        $viewer = $request->user();
        $response = InboundDocumentResponse::findOrFail($id);

        $viewerPosLevel = $viewer->position ? (int) $viewer->position->level : 99;
        $isDg = ($viewerPosLevel <= 1);
        $isDrafter = ((int) $response->drafted_by === (int) $viewer->id);
        $isCurrentApprover = ((int) $response->current_approver_id === (int) $viewer->id && $response->status === 'UNDER_REVIEW');
        $isReturnedCustodian = ($response->status === 'RETURNED' && (
            (int) $response->current_approver_id === (int) $viewer->id
            || (empty($response->current_approver_id) && $isDrafter)
        ));

        if (in_array($response->status, ['APPROVED_BY_DG', 'COMPLETED', 'CANCELLED'], true)) {
            return response()->json(['message' => 'ឯកសារត្រូវបានអនុម័ត ឬបញ្ចប់រួចរាល់ មិនអាចកែប្រែបានឡើយ!'], 403);
        }

        // អាចកែប្រែបានលុះត្រាតែឯកសារស្ថិតនៅលើដៃខ្លួនប៉ុណ្ណោះ (Drafter ពេល DRAFT, អ្នកទទួលពេល RETURNED, ឬ Current Approver ពេល UNDER_REVIEW)
        $canEdit = ($isDrafter && $response->status === 'DRAFT')
            || $isReturnedCustodian
            || $isCurrentApprover;

        if (!$canEdit) {
            if ($isDrafter && $response->status === 'UNDER_REVIEW') {
                return response()->json(['message' => 'លិខិតនេះបានដាក់ស្នើឆ្លងហើយ មិនអាចកែសម្រួលផ្ទាល់បានឡើយ លុះត្រាតែថ្នាក់ដឹកនាំបញ្ជូនត្រឡប់មកវិញ!'], 403);
            }
            return response()->json(['message' => 'លោកអ្នកអាចកែប្រែលិខិតនេះបាន លុះត្រាតែឯកសារត្រូវបានបញ្ជូនមកលោកអ្នកប៉ុណ្ណោះ!'], 403);
        }

        $isDraft = filter_var($request->input('is_draft', false), FILTER_VALIDATE_BOOLEAN);

        $rules = [
            'inbound_document_id' => 'nullable|exists:inbound_documents,id',
            'inbound_document_ids' => 'nullable',
            'response_type' => 'required|in:REPORT,SUBMISSION_NOTE,LETTER',
            'response_number' => 'nullable|string|max:100',
            'format_version' => 'nullable|integer|in:1,2,3',
            'recipient_type' => 'nullable|string|in:INTERNAL,EXTERNAL',
            'recipient_text' => 'nullable|string|max:500',
            'title' => 'required|string|max:500',
            'header_organization' => 'nullable|string|max:255',
            'reference_note' => 'nullable|string',
            'references' => 'nullable|array',
            'closing_phrase_1' => 'nullable|string',
            'closing_phrase_2' => 'nullable|string',
            'body_html' => 'nullable|string',
            'lunar_date_kh' => 'nullable|string|max:255',
            'solar_date_kh' => 'nullable|string|max:255',
            'content' => 'nullable|string',
            'sign_title' => 'nullable|string|max:255',
            'sign_name' => 'nullable|string|max:255',
            'response_file' => 'nullable|file|max:51200',
            'comment' => 'nullable|string',
            'change_summary' => 'nullable|string|max:500',
        ];

        if (!$isDraft && (($isDrafter && $response->status === 'DRAFT') || $isReturnedCustodian)) {
            $rules['forwarded_to_id'] = 'required|exists:users,id';
        }

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $existingLinkedIds = $response->linkedInboundDocuments()->pluck('inbound_documents.id')->all();
        if (empty($existingLinkedIds) && $response->inbound_document_id) {
            $existingLinkedIds = [(int) $response->inbound_document_id];
        }
        $resolvedInboundIds = $this->resolveAndValidateInboundDocIds($request, $viewer, $existingLinkedIds);

        $oldUnitType = $response->issuing_unit_type ?? 'DEPARTMENT';
        $oldUnitId = (int) ($response->issuing_unit_id ?: ($response->department_id ?: 1));
        $oldRespType = $response->response_type ?? 'REPORT';
        $oldYear = (int) ($response->number_year ?: Carbon::now('Asia/Phnom_Penh')->year);

        $updated = DB::transaction(function () use ($request, $viewer, $response, $isDraft, $isDrafter, $isCurrentApprover, $isReturnedCustodian, $isDg, $viewerPosLevel, $resolvedInboundIds) {
            $oldContent = $response->content;
            $oldTitle = $response->title;
            $oldRef = $response->reference_note;
            $wasReturned = ($response->status === 'RETURNED');
            $currentRound = $this->getCurrentRoundNumber($response);

            $filePath = $response->file_path;
            $fileName = $response->file_name;
            if ($request->hasFile('response_file')) {
                // រក្សាទុក PDF កំណែមុន (ជាពិសេសកំណែដែលថ្នាក់ដឹកនាំបានគូសកែ) ក្នុង revisions ដោយមិនលុបចោលពី MinIO ឡើយ!
                $this->ensureCurrentFileArchived($response, $viewer);
                $file = $request->file('response_file');
                $fileName = $file->getClientOriginalName();
                $filePath = StorageService::store($file, 'inbound_documents/responses');
            }

            $responseType = $request->input('response_type', $response->response_type);
            $responseTypeKh = match ($responseType) {
                'SUBMISSION_NOTE' => 'កំណត់បង្ហាញ',
                'LETTER' => 'លិខិត',
                default => 'របាយការណ៍',
            };

            $updateData = [
                'response_type' => $responseType,
                'title' => $request->input('title', $response->title),
                'header_organization' => $request->input('header_organization', $response->header_organization),
                'reference_note' => $request->input('reference_note', $response->reference_note),
                'content' => $request->input('content', $response->content),
                'sign_title' => $request->input('sign_title', $response->sign_title),
                'sign_name' => $request->input('sign_name', $response->sign_name),
                'file_path' => $filePath,
                'file_name' => $fileName,
            ];

            if ($request->has('response_number')) {
                $newResponseNumber = $request->filled('response_number')
                    ? trim((string) $request->input('response_number'))
                    : null;
                if ($newResponseNumber !== (string) $response->response_number) {
                    if (!DocumentNumberService::canUserEditDocumentNumber($viewer, $response)) {
                        abort(403, 'លោកអ្នកមិនមានសិទ្ធិកែប្រែលេខឯកសារឡើយ ដោយសារប្រធាននាយកដ្ឋានបានចុះហត្ថលេខារួចហើយ (អនុញ្ញាតតែចាប់ពីប្រធាននាយកដ្ឋានឡើងទៅ)!');
                    }
                    $updateData['response_number'] = $newResponseNumber;
                    $parsedSeq = DocumentNumberService::parseSequenceNumber($newResponseNumber);
                    if ($parsedSeq !== null) {
                        $yearKhmer = Carbon::now('Asia/Phnom_Penh')->year;
                        $unitType = $response->issuing_unit_type ?? 'DEPARTMENT';
                        $unitId = (int) ($response->issuing_unit_id ?: $response->department_id);
                        $abbr = strtoupper($responseType) === 'LETTER'
                            ? null
                            : DocumentNumberService::getUnitAbbr($unitType, $unitId);
                        $updateData['number_seq'] = $parsedSeq;
                        $updateData['number_year'] = $yearKhmer;
                        $updateData['number_suffix'] = $abbr;
                    } else {
                        $updateData['number_seq'] = null;
                        $updateData['number_year'] = null;
                        $updateData['number_suffix'] = null;
                    }
                }
            }
            if ($request->has('format_version')) {
                $updateData['format_version'] = (int) $request->input('format_version');
            }
            if ($request->has('recipient_type')) {
                $updateData['recipient_type'] = $request->input('recipient_type');
            }
            if ($request->has('recipient_text')) {
                $updateData['recipient_text'] = $request->input('recipient_text');
            }
            if ($request->has('references')) {
                $updateData['references'] = $request->input('references');
            }
            if ($request->has('closing_phrase_1')) {
                $updateData['closing_phrase_1'] = $request->input('closing_phrase_1');
            }
            if ($request->has('closing_phrase_2')) {
                $updateData['closing_phrase_2'] = $request->input('closing_phrase_2');
            }
            if ($request->has('body_html')) {
                $bodyHtml = $request->input('body_html');
                $updateData['body_html'] = $bodyHtml ? \App\Services\FileUrlService::normalizeContentForStorage($bodyHtml) : null;
            }
            if ($request->has('lunar_date_kh')) {
                $updateData['lunar_date_kh'] = $request->input('lunar_date_kh');
            }
            if ($request->has('solar_date_kh')) {
                $updateData['solar_date_kh'] = $request->input('solar_date_kh');
            }

            $dummyModel = clone $response;
            $dummyModel->fill($updateData);
            $updateData['content_hash'] = $dummyModel->computeContentHash();

            if (!empty($updateData['body_html']) && ($dummyModel->format_version ?? 1) === 2) {
                $updateData['content'] = (new DocumentRenderService())->renderHtml($dummyModel);
            }

            if ($resolvedInboundIds !== null) {
                $updateData['inbound_document_id'] = $resolvedInboundIds[0] ?? null;
            }

            // Record Revision when content/title/ref/file changed
            $newContent = $request->input('content');
            $newTitle = $request->input('title');
            $newRef = $request->input('reference_note');
            $uploadedNewFile = $request->hasFile('response_file');

            if (($dummyModel->format_version ?? 1) === 3) {
                $updateData['content'] = null;
                $updateData['body_html'] = null;
            }

            $hasChanged = (trim((string)$oldContent) !== trim((string)$newContent))
                || ($oldTitle !== $newTitle)
                || ($oldRef !== $newRef)
                || $uploadedNewFile;

            if ($hasChanged) {
                $latestRevNum = \App\Models\InboundDocumentResponseRevision::where('response_id', $response->id)->max('revision_number') ?: 1;
                $roleLabel = $isDrafter ? 'អ្នករៀបចំ' : ($isDg ? 'ឯកឧត្តមអគ្គនាយក' : 'ថ្នាក់ដឹកនាំ');
                $roundKh = DocumentNumberService::toKhmerDigits($currentRound);
                $defaultSummary = $uploadedNewFile
                    ? ($wasReturned
                        ? "{$roleLabel} ({$viewer->name_kh}) បានបង្ហោះឯកសារ PDF កែសម្រួលថ្មី (ជុំទី {$roundKh}) ({$fileName})"
                        : "{$roleLabel} ({$viewer->name_kh}) បានបង្ហោះឯកសារ PDF កំណែថ្មី ({$fileName})")
                    : "{$roleLabel} ({$viewer->name_kh}) បានកែសម្រួលខ្លឹមសារ";
                $summary = $request->input('change_summary') ?: $defaultSummary;

                \App\Models\InboundDocumentResponseRevision::create([
                    'response_id' => $response->id,
                    'user_id' => $viewer->id,
                    'revision_number' => $latestRevNum + 1,
                    'title' => $newTitle,
                    'header_organization' => $updateData['header_organization'],
                    'reference_note' => $newRef,
                    'content' => $newContent,
                    'sign_title' => $updateData['sign_title'],
                    'sign_name' => $updateData['sign_name'],
                    'change_summary' => $summary,
                    'file_path' => $uploadedNewFile ? $filePath : null,
                    'file_name' => $uploadedNewFile ? $fileName : null,
                    'revision_type' => $uploadedNewFile ? 'REVISED_UPLOAD' : 'CONTENT_EDIT',
                    'round_number' => $currentRound,
                ]);

                \App\Models\InboundDocumentResponseApproval::create([
                    'response_id' => $response->id,
                    'user_id' => $viewer->id,
                    'action' => 'EDIT',
                    'stage' => $response->current_stage,
                    'comment' => $uploadedNewFile
                        ? "បានបង្ហោះឯកសារ PDF កែសម្រួលថ្មី (កំណែទី " . ($latestRevNum + 1) . ")"
                        : "បានកែសម្រួលខ្លឹមសារ{$responseTypeKh} (កំណែទី " . ($latestRevNum + 1) . ")",
                    'forwarded_to_id' => $response->current_approver_id,
                ]);
            }

            if ($isDraft && ($isDrafter || $isReturnedCustodian)) {
                // កុំទម្លាក់ស្ថានភាព RETURNED ទៅ DRAFT (ឯកជន) ដើម្បីកុំឱ្យបាត់ដានពីតារាងថ្នាក់ដឹកនាំដែលបានបញ្ជូនត្រឡប់
                $updateData['status'] = ($response->status === 'RETURNED') ? 'RETURNED' : 'DRAFT';
                $updateData['current_approver_id'] = $viewer->id;
                $response->update($updateData);
                if ($resolvedInboundIds !== null) {
                    $this->syncLinkedInboundDocuments($response, $resolvedInboundIds);
                }
                return $response;
            }

            // If approver editing while UNDER_REVIEW and not selecting a forward target:
            if ($isCurrentApprover && !$request->filled('forwarded_to_id')) {
                $response->update($updateData);
                if ($resolvedInboundIds !== null) {
                    $this->syncLinkedInboundDocuments($response, $resolvedInboundIds);
                }
                return $response;
            }

            // Submit / Forward Upward
            if ($request->filled('forwarded_to_id')) {
                $targetReviewer = User::with('position')->findOrFail($request->input('forwarded_to_id'));
                WorkflowRecipientService::validateForward($viewer, $targetReviewer, $response);

                // Single Trigger: Assign official number if Unit Head forwards outside issuing unit
                $assignedNumber = DocumentNumberService::assign($response, $viewer, $targetReviewer);
                $assignedNotice = $assignedNumber ? " (បានចុះលេខផ្លូវការ៖ {$assignedNumber})" : '';

                $reviewerLevel = $targetReviewer->position ? (int) $targetReviewer->position->level : 99;

                $stage = match (true) {
                    $reviewerLevel === 1 => 'DG',
                    $reviewerLevel === 2 => 'LEADERSHIP',
                    $reviewerLevel <= 5 => 'DEPARTMENT',
                    default => 'OFFICE',
                };

                $updateData['status'] = 'UNDER_REVIEW';
                $updateData['current_approver_id'] = $targetReviewer->id;
                $updateData['current_stage'] = $stage;
                $updateData['submitted_at'] = Carbon::now();

                $response->update($updateData);
                $response->attachedLetters()->update([
                    'status' => 'UNDER_REVIEW',
                    'current_approver_id' => $targetReviewer->id,
                    'current_stage' => $stage,
                ]);

                $viewerStage = match (true) {
                    $viewerPosLevel === 1 => 'DG',
                    $viewerPosLevel === 2 => 'LEADERSHIP',
                    $viewerPosLevel <= 5 => 'DEPARTMENT',
                    default => 'OFFICE',
                };

                $roundKh = DocumentNumberService::toKhmerDigits($currentRound);
                $defaultForwardComment = ($isDrafter && $wasReturned)
                    ? "បានកែសម្រួល{$responseTypeKh} និងដាក់ស្នើឆ្លងសារដើមឡើងវិញ (ជុំទី {$roundKh})"
                    : "បានកែសម្រួល និងចារឆ្លងបន្ត{$responseTypeKh}";

                InboundDocumentResponseApproval::create([
                    'response_id' => $response->id,
                    'user_id' => $viewer->id,
                    'action' => $isDrafter ? 'SUBMIT' : 'FORWARD',
                    'stage' => $viewerStage,
                    'comment' => ($request->input('comment') ?: $defaultForwardComment) . $assignedNotice,
                    'forwarded_to_id' => $targetReviewer->id,
                ]);

                if ($response->inbound_document_id) {
                    InboundDocumentMovement::create([
                        'inbound_document_id' => $response->inbound_document_id,
                        'user_id' => $viewer->id,
                        'action' => $isDrafter ? 'RESPONSE_SUBMITTED' : 'RESPONSE_FORWARDED',
                        'comment' => "បានកែសម្រួល និងចារឆ្លង{$responseTypeKh} ទៅកាន់ " . ($targetReviewer->name_kh ?? $targetReviewer->name) . $assignedNotice . ($request->input('comment') ? " ៖ «" . $request->input('comment') . "»" : ""),
                    ]);
                }

                // Telegram Notification
                $this->telegram->notifyResponseSubmitted($response, $viewer, $targetReviewer);
            } else {
                $response->update($updateData);

                if ($response->inbound_document_id && $isCurrentApprover) {
                    InboundDocumentMovement::create([
                        'inbound_document_id' => $response->inbound_document_id,
                        'user_id' => $viewer->id,
                        'action' => 'DOCUMENT_UPDATED',
                        'comment' => "ថ្នាក់ដឹកនាំ (" . ($viewer->name_kh ?? $viewer->name) . ") បានកែសម្រួលខ្លឹមសារ{$responseTypeKh}",
                    ]);
                }
            }

            if ($resolvedInboundIds !== null) {
                $this->syncLinkedInboundDocuments($response, $resolvedInboundIds);
            }

            $attInput = $request->input('attached_letters');
            if (is_string($attInput)) {
                $attInput = json_decode($attInput, true);
            }
            if (is_array($attInput)) {
                $this->syncAttachedLetters($response, $attInput, $viewer);
            }

            return $response;
        });

        // ធ្វើសមកាលកម្ម counter ឡើងវិញតាម MAX(number_seq) ពិតប្រាកដ
        $newUnitType = $updated->issuing_unit_type ?? 'DEPARTMENT';
        $newUnitId = (int) ($updated->issuing_unit_id ?: ($updated->department_id ?: 1));
        $newRespType = $updated->response_type ?? 'REPORT';
        $newYear = (int) ($updated->number_year ?: Carbon::now('Asia/Phnom_Penh')->year);
        DocumentNumberService::resyncCounter($newUnitType, $newUnitId, $newYear, $newRespType);
        if ($oldUnitType !== $newUnitType || $oldUnitId !== $newUnitId || $oldRespType !== $newRespType || $oldYear !== $newYear) {
            DocumentNumberService::resyncCounter($oldUnitType, $oldUnitId, $oldYear, $oldRespType);
        }

        return response()->json([
            'message' => $isDraft ? 'បានរក្សាទុកសេចក្តីព្រាងដោយជោគជ័យ!' : 'បានកែសម្រួល និងរក្សាទុកដោយជោគជ័យ!',
            'data' => $updated->load(['draftedByUser', 'currentApprover', 'inboundDocument', 'linkedInboundDocuments', 'revisions.user.position']),
        ]);
    }

    /**
     * Quick update of response content and positioning of draggable opinion boxes
     */
    public function updateContent($id, Request $request)
    {
        $viewer = $request->user() ?: Auth::user();
        if (!$viewer) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $response = InboundDocumentResponse::findOrFail($id);

        // Check locked status: completed/approved docs or numbered docs are locked
        $isLocked = in_array($response->status, ['APPROVED_BY_DG', 'COMPLETED', 'CANCELLED']);
        if ($isLocked) {
            return response()->json(['message' => 'ឯកសារត្រូវបានចាក់សោ មិនអាចកែប្រែបានឡើយ!'], 403);
        }

        $isDrafter = ((int) $response->drafted_by === (int) $viewer->id);
        $isCurrentApprover = ((int) $response->current_approver_id === (int) $viewer->id);

        // Allow only: drafter in DRAFT/RETURNED; current approver while UNDER_REVIEW; never when locked
        $canEdit = ($isDrafter && in_array($response->status, ['DRAFT', 'RETURNED']))
            || ($isCurrentApprover && $response->status === 'UNDER_REVIEW');

        if (!$canEdit) {
            return response()->json(['message' => 'លោកអ្នកពុំមានសិទ្ធិកែប្រែខ្លឹមសារ ឬទីតាំងហត្ថលេខានៃលិខិតនេះឡើយ!'], 403);
        }

        $validator = Validator::make($request->all(), [
            'content' => 'nullable|string',
            'body_html' => 'nullable|string',
            'format_version' => 'nullable|integer',
            'title' => 'nullable|string|max:500',
            'recipient_type' => 'nullable|string|in:INTERNAL,EXTERNAL',
            'recipient_text' => 'nullable|string|max:500',
            'references' => 'nullable|array',
            'closing_phrase_1' => 'nullable|string',
            'closing_phrase_2' => 'nullable|string',
            'lunar_date_kh' => 'nullable|string',
            'solar_date_kh' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        DB::transaction(function () use ($response, $viewer, $isDrafter, $request) {
            $isStructured = $request->has('body_html') || ($response->format_version === 2 && $request->has('references'));

            if ($isStructured) {
                $response->format_version = (int) $request->input('format_version', 2);
                if ($request->has('title')) {
                    $response->title = $request->input('title');
                }
                if ($request->has('recipient_type')) {
                    $response->recipient_type = $request->input('recipient_type');
                }
                if ($request->has('recipient_text')) {
                    $response->recipient_text = $request->input('recipient_text');
                }
                if ($request->has('references')) {
                    $response->references = $request->input('references');
                }
                if ($request->has('closing_phrase_1')) {
                    $response->closing_phrase_1 = $request->input('closing_phrase_1');
                }
                if ($request->has('closing_phrase_2')) {
                    $response->closing_phrase_2 = $request->input('closing_phrase_2');
                }
                if ($request->has('body_html')) {
                    $bodyHtml = $request->input('body_html');
                    $response->body_html = $bodyHtml ? \App\Services\FileUrlService::normalizeContentForStorage($bodyHtml) : null;
                }
                if ($request->has('lunar_date_kh')) {
                    $response->lunar_date_kh = $request->input('lunar_date_kh');
                }
                if ($request->has('solar_date_kh')) {
                    $response->solar_date_kh = $request->input('solar_date_kh');
                }

                $response->content_hash = $response->computeContentHash();
                $response->content = (new DocumentRenderService())->renderHtml($response);
            } else {
                $response->content = $request->input('content');
            }

            $response->save();

            $latestRevNum = InboundDocumentResponseRevision::where('response_id', $response->id)->max('revision_number') ?: 1;
            $roleLabel = $isDrafter ? 'អ្នកព្រាង' : 'អ្នកពិនិត្យ';
            $viewerName = $viewer->name_kh ?: $viewer->name;
            $summary = "{$roleLabel} ({$viewerName}) បានកែប្រែខ្លឹមសារ";

            InboundDocumentResponseRevision::create([
                'response_id' => $response->id,
                'user_id' => $viewer->id,
                'revision_number' => $latestRevNum + 1,
                'title' => $response->title,
                'header_organization' => $response->header_organization,
                'reference_note' => $response->reference_note,
                'content' => $response->content,
                'sign_title' => $response->sign_title,
                'sign_name' => $response->sign_name,
                'change_summary' => $summary,
            ]);
        });

        $renderService = new DocumentRenderService();

        return response()->json([
            'message' => 'បានរក្សាទុកទីតាំង និងខ្លឹមសារឯកសារដោយជោគជ័យ!',
            'content' => $response->content,
            'body_html' => $response->body_html,
            'format_version' => $response->format_version,
            'rendered_html' => $renderService->renderHtml($response),
        ]);
    }

    /**
     * Get opinion placement slots for a document.
     */
    public function getOpinionSlots($id)
    {
        $doc = InboundDocumentResponse::with(['draftedByUser.position', 'department', 'office'])->findOrFail($id);
        $renderService = new DocumentRenderService();
        $opinions = $renderService->getOpinionsData($doc);

        $occupiedSlots = array_column($opinions, 'slot');
        $allAllowedSlots = ['OPINION_LEFT_1', 'OPINION_LEFT_2', 'OPINION_LEFT_3', 'OPINION_LEFT_4', 'OPINION_LEFT_5', 'OPINION_LEFT_6'];
        $vacantSlots = array_values(array_diff($allAllowedSlots, $occupiedSlots));

        return response()->json([
            'drafter_block' => [
                'user_id' => $doc->drafted_by,
                'name_kh' => $doc->draftedByUser?->name_kh ?? $doc->draftedByUser?->name,
                'role_title' => $doc->sign_title ?? $doc->draftedByUser?->position?->title_kh ?? 'មន្ត្រី',
                'is_locked' => true,
                'slot' => 'DRAFTER_RIGHT',
                'description' => 'ទីតាំងកាលបរិច្ឆេទ និងហត្ថលេខារបស់អ្នកបង្កើតរបាយការណ៍ត្រូវបានរក្សាទុកជាអចិន្ត្រៃយ៍ មិនអាចជំនួសបានឡើយ',
            ],
            'opinions' => $opinions,
            'vacant_slots' => $vacantSlots,
        ]);
    }

    /**
     * Drag-and-drop update of an opinion box placement.
     */
    public function updateOpinionPlacement($id, Request $request)
    {
        $viewer = $request->user();
        $doc = InboundDocumentResponse::findOrFail($id);

        // 1. Hard Guard: Cannot modify approved/completed/cancelled document
        if (in_array($doc->status, ['APPROVED_BY_DG', 'COMPLETED', 'CANCELLED'], true)) {
            return response()->json([
                'message' => 'ឯកសារត្រូវបានអនុម័តចប់សព្វគ្រប់រួចរាល់ មិនអាចកែប្រែទីតាំងបានឡើយ'
            ], 422);
        }

        // 1B. Hard Guard: Document must currently be forwarded to viewer
        if ($doc->status !== 'UNDER_REVIEW' || (int) $doc->current_approver_id !== (int) $viewer->id) {
            return response()->json([
                'message' => 'លោកអ្នកអាចកែប្រែទីតាំងប្រអប់មតិបាន លុះត្រាតែឯកសារត្រូវបានបញ្ជូនមកលោកអ្នកប៉ុណ្ណោះ!'
            ], 403);
        }

        $request->validate([
            'approval_id' => 'required|exists:inbound_document_response_approvals,id',
            'target_slot' => 'required|string',
        ]);

        $approval = InboundDocumentResponseApproval::where('response_id', $doc->id)
            ->where('id', $request->input('approval_id'))
            ->firstOrFail();

        // 2. Ownership check: Can only move own box
        if ((int) $approval->user_id !== (int) $viewer->id) {
            return response()->json([
                'message' => 'លោកអ្នកអាចរើបានតែប្រអប់មតិផ្ទាល់ខ្លួនប៉ុណ្ណោះ!'
            ], 403);
        }

        $targetSlot = $request->input('target_slot');

        // 3. Hard Guard: Drafter Area is strictly prohibited
        $allowedLeaderSlots = ['OPINION_LEFT_1', 'OPINION_LEFT_2', 'OPINION_LEFT_3', 'OPINION_LEFT_4', 'OPINION_LEFT_5', 'OPINION_LEFT_6'];
        if ($targetSlot === 'DRAFTER_AREA' || $targetSlot === 'DRAFTER_RIGHT' || !in_array($targetSlot, $allowedLeaderSlots, true)) {
            return response()->json([
                'message' => 'ទីតាំងកាលបរិច្ឆេទ និងហត្ថលេខារបស់អ្នកបង្កើតរបាយការណ៍ត្រូវបានរក្សាទុកជាអចិន្ត្រៃយ៍ មិនអាចជំនួសបានឡើយ'
            ], 422);
        }

        // 4. Check if target slot is occupied by another approval
        $conflict = ResponseOpinionPlacement::where('response_id', $doc->id)
            ->where('slot', $targetSlot)
            ->where('approval_id', '!=', $approval->id)
            ->exists();

        if ($conflict) {
            return response()->json([
                'message' => 'Slot នេះត្រូវបានកាន់កាប់ដោយប្រអប់មតិយោបល់ផ្សេងទៀតរួចហើយ!'
            ], 409);
        }

        // 5. Update or create placement
        $placement = ResponseOpinionPlacement::firstOrNew([
            'response_id' => $doc->id,
            'approval_id' => $approval->id,
        ]);

        $history = $placement->movement_history ?? [];
        $history[] = [
            'from' => $placement->slot,
            'to' => $targetSlot,
            'moved_at' => now()->toIso8601String(),
            'user_id' => $viewer->id,
        ];

        $placement->user_id = $viewer->id;
        $placement->slot = $targetSlot;
        $placement->movement_history = $history;
        $placement->save();

        return response()->json([
            'success' => true,
            'message' => 'បានផ្លាស់ប្តូរទីតាំងប្រអប់មតិយោបល់ដោយជោគជ័យ!',
            'placement' => $placement,
        ]);
    }

    /**
     * Get standalone rendered HTML for viewing or printing.
     */
    public function getRenderedHtml($id)
    {
        $doc = InboundDocumentResponse::findOrFail($id);
        $renderService = new DocumentRenderService();

        return response($renderService->renderHtml($doc))
            ->header('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * 6. សកម្មភាពពិនិត្យឆ្លង (Review Action: FORWARD, RETURN, DG_APPROVE)
     */
    public function reviewAction($id, Request $request)
    {
        $viewer = $request->user();

        $validator = Validator::make($request->all(), [
            'action' => 'required|in:FORWARD,RETURN,DG_APPROVE,HOLD',
            'forwarded_to_id' => 'required_if:action,FORWARD|nullable|exists:users,id',
            'return_to_user_id' => 'nullable|exists:users,id',
            'comment' => 'required_if:action,RETURN|nullable|string',
            'response_number' => 'nullable|string|max:100',
            'content' => 'nullable|string',
            'annotated_file' => 'nullable|file|max:51200',
        ], [
            'comment.required_if' => 'សូមបញ្ចូលមូលហេតុ ឬចំណុចដែលត្រូវកែសម្រួលមុនពេលបញ្ជូនត្រឡប់!',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $action = $request->input('action');
        $comment = $request->input('comment');

        return DB::transaction(function () use ($id, $action, $comment, $request, $viewer) {
            // Lock the response row for update to prevent race conditions & double submissions
            $response = InboundDocumentResponse::with('inboundDocument')->where('id', $id)->lockForUpdate()->firstOrFail();

            $isAdmin = (strtoupper($viewer->level ?? '') === 'ADMIN');
            $viewerPosLevel = $viewer->position ? (int) $viewer->position->level : 99;
            $isDg = ($viewerPosLevel <= 1); // Strictly DG position (level 1), ADMIN is not DG

            $isDrafter = ((int) $response->drafted_by === (int) $viewer->id);
            $canReviewReturnedAsIntermediate = ($response->status === 'RETURNED'
                && (int) $response->current_approver_id === (int) $viewer->id
                && !$isDrafter);

            if ($response->status !== 'UNDER_REVIEW' && !$canReviewReturnedAsIntermediate) {
                return response()->json(['message' => 'លិខិតនេះមិនស្ថិតក្នុងការពិនិត្យឆ្លងឡើយ!'], 400);
            }

            // Only the designated current_approver can review (Admin cannot act as another approver)
            if ((int) $response->current_approver_id !== (int) $viewer->id) {
                return response()->json(['message' => 'លោកអ្នកពុំមែនជាថ្នាក់ដឹកនាំទទួលបន្ទុកពិនិត្យលិខិតនេះឡើយ!'], 403);
            }

            // Apply manual document number override if user entered/edited it in review modal
            if ($request->filled('response_number')) {
                $manualNum = trim((string) $request->input('response_number'));
                if ($manualNum !== '' && $manualNum !== (string) $response->response_number) {
                    if (!DocumentNumberService::canUserEditDocumentNumber($viewer, $response)) {
                        abort(403, 'លោកអ្នកមិនមានសិទ្ធិកែប្រែលេខឯកសារឡើយ ដោយសារប្រធាននាយកដ្ឋានបានចុះហត្ថលេខារួចហើយ (អនុញ្ញាតតែចាប់ពីប្រធាននាយកដ្ឋានឡើងទៅ)!');
                    }
                    $response->response_number = $manualNum;
                    $parsedSeq = DocumentNumberService::parseSequenceNumber($manualNum);
                    $yearKhmer = Carbon::now('Asia/Phnom_Penh')->year;
                    $unitType = $response->issuing_unit_type ?? 'DEPARTMENT';
                    $unitId = (int) ($response->issuing_unit_id ?: $response->department_id);
                    if ($parsedSeq !== null) {
                        $abbr = strtoupper($response->response_type ?? 'REPORT') === 'LETTER'
                            ? null
                            : DocumentNumberService::getUnitAbbr($unitType, $unitId);
                        $response->number_seq = $parsedSeq;
                        $response->number_year = $yearKhmer;
                        $response->number_suffix = $abbr;
                    } else {
                        $response->number_seq = null;
                        $response->number_year = null;
                        $response->number_suffix = null;
                    }
                    $response->save();
                    DocumentNumberService::resyncCounter($unitType, $unitId, $yearKhmer, $response->response_type ?? 'REPORT');
                }
            }

            // 2A: If approver annotated/marked up directly on uploaded PDF (including on RETURN so drafter & future reviewers see red/blue revision notes!)
            if ($request->hasFile('annotated_file')) {
                // រក្សាទុក PDF កំណែមុនក្នុង revisions ដោយមិនលុបចោលពី MinIO ឡើយ!
                $this->ensureCurrentFileArchived($response, $viewer);
                $currentRound = $this->getCurrentRoundNumber($response);

                $file = $request->file('annotated_file');
                $newFileName = $file->getClientOriginalName();
                $newFilePath = StorageService::store($file, 'inbound_documents/responses');

                $response->file_path = $newFilePath;
                $response->file_name = $newFileName;
                $response->save();

                $latestRevNum = \App\Models\InboundDocumentResponseRevision::where('response_id', $response->id)->max('revision_number') ?: 1;
                $roleLabel = ($isDg ? 'ឯកឧត្តមអគ្គនាយក' : 'ថ្នាក់ដឹកនាំ');
                $viewerName = $viewer->name_kh ?: $viewer->name;
                $returnNoteSnippet = trim((string) $comment);
                $summary = $action === 'RETURN'
                    ? "{$roleLabel} ({$viewerName}) បានគូសណែនាំកែសម្រួលលើ PDF និងបញ្ជូនត្រឡប់" . ($returnNoteSnippet !== '' ? " ៖ {$returnNoteSnippet}" : '')
                    : "{$roleLabel} ({$viewerName}) បានដាក់មតិយោបល់ និងហត្ថលេខាលើ PDF";

                \App\Models\InboundDocumentResponseRevision::create([
                    'response_id' => $response->id,
                    'user_id' => $viewer->id,
                    'revision_number' => $latestRevNum + 1,
                    'title' => $response->title,
                    'header_organization' => $response->header_organization,
                    'reference_note' => $response->reference_note,
                    'content' => null,
                    'sign_title' => $response->sign_title,
                    'sign_name' => $response->sign_name,
                    'change_summary' => $summary,
                    'file_path' => $newFilePath,
                    'file_name' => $newFileName,
                    'revision_type' => $action === 'RETURN' ? 'RETURN_MARKUP' : 'LEADER_ANNOTATION',
                    'round_number' => $currentRound,
                ]);
            }

            // If approver attached / updated report content with their opinion & signature
            if ($request->filled('content') && trim((string)$response->content) !== trim((string)$request->input('content'))) {
                $newContent = $request->input('content');
                $response->content = $newContent;
                $response->save();

                $latestRevNum = \App\Models\InboundDocumentResponseRevision::where('response_id', $response->id)->max('revision_number') ?: 1;
                $roleLabel = ($isDg ? 'ឯកឧត្តមអគ្គនាយក' : 'ថ្នាក់ដឹកនាំ');
                $viewerName = $viewer->name_kh ?: $viewer->name;
                $summary = "{$roleLabel} ({$viewerName}) បានបញ្ចូលមតិយោបល់ និងហត្ថលេខាលើឯកសារ";

                \App\Models\InboundDocumentResponseRevision::create([
                    'response_id' => $response->id,
                    'user_id' => $viewer->id,
                    'revision_number' => $latestRevNum + 1,
                    'title' => $response->title,
                    'header_organization' => $response->header_organization,
                    'reference_note' => $response->reference_note,
                    'content' => $newContent,
                    'sign_title' => $response->sign_title,
                    'sign_name' => $response->sign_name,
                    'change_summary' => $summary,
                ]);
            }
            if ($action === 'FORWARD') {
                $nextReviewer = User::with('position')->findOrFail($request->input('forwarded_to_id'));

                // Server-side validation of forward and non-head guard
                WorkflowRecipientService::validateForward($viewer, $nextReviewer, $response);

                $reviewerLevel = $nextReviewer->position ? (int) $nextReviewer->position->level : 99;

                $nextStage = match (true) {
                    $reviewerLevel === 1 => 'DG',
                    $reviewerLevel === 2 => 'LEADERSHIP',
                    $reviewerLevel <= 5 => 'DEPARTMENT',
                    default => 'OFFICE',
                };

                $viewerStage = match (true) {
                    $viewerPosLevel === 1 => 'DG',
                    $viewerPosLevel === 2 => 'LEADERSHIP',
                    $viewerPosLevel <= 5 => 'DEPARTMENT',
                    default => 'OFFICE',
                };

                // Single Trigger: Assign number if Unit Head forwards outside issuing unit
                $assignedNumber = DocumentNumberService::assign($response, $viewer, $nextReviewer);
                $assignedNotice = $assignedNumber ? " (បានចុះលេខផ្លូវការ៖ {$assignedNumber})" : '';

                $updateFields = [
                    'current_approver_id' => $nextReviewer->id,
                    'current_stage' => $nextStage,
                    'status' => 'UNDER_REVIEW',
                ];

                $response->update($updateFields);
                $response->attachedLetters()->update([
                    'current_approver_id' => $nextReviewer->id,
                    'current_stage' => $nextStage,
                    'status' => 'UNDER_REVIEW',
                ]);

                InboundDocumentResponseApproval::create([
                    'response_id' => $response->id,
                    'user_id' => $viewer->id,
                    'action' => 'FORWARD',
                    'stage' => $viewerStage,
                    'comment' => ($comment ?: "បានពិនិត្យ និងចារបញ្ជូនបន្តជូន {$nextReviewer->name_kh}") . $assignedNotice,
                    'forwarded_to_id' => $nextReviewer->id,
                ]);

                if ($response->inbound_document_id) {
                    $responseTypeKh = match ($response->response_type) {
                        'SUBMISSION_NOTE' => 'កំណត់បង្ហាញ',
                        'LETTER' => 'លិខិត',
                        default => 'របាយការណ៍',
                    };
                    InboundDocumentMovement::create([
                        'inbound_document_id' => $response->inbound_document_id,
                        'user_id' => $viewer->id,
                        'action' => 'RESPONSE_FORWARDED',
                        'comment' => "បានពិនិត្យ និងបញ្ជូនបន្ត{$responseTypeKh} ទៅកាន់ " . ($nextReviewer->name_kh ?? $nextReviewer->name) . $assignedNotice . ($comment ? " ៖ «{$comment}»" : ""),
                    ]);
                }

                $this->telegram->notifyResponseForwarded($response, $viewer, $nextReviewer, $comment);
            } elseif ($action === 'RETURN') {
                // 1A: Default return to original drafter, or allow returning to a previous lower-ranked participant in the approval chain
                $requestedReturnToId = $request->filled('return_to_user_id')
                    ? (int) $request->input('return_to_user_id')
                    : (int) $response->drafted_by;

                $priorParticipantIds = $response->approvals()
                    ->get(['user_id', 'forwarded_to_id'])
                    ->flatMap(fn($a) => [(int) $a->user_id, (int) $a->forwarded_to_id])
                    ->push((int) $response->drafted_by)
                    ->filter(fn($uid) => $uid > 0 && $uid !== (int) $viewer->id)
                    ->unique()
                    ->values()
                    ->all();

                if (!in_array($requestedReturnToId, $priorParticipantIds, true)) {
                    abort(422, 'អាចបញ្ជូនត្រឡប់បានតែទៅកាន់អ្នករៀបចំដើម ឬថ្នាក់ដឹកនាំដែលធ្លាប់ឆ្លងឯកសារនេះពីមុនប៉ុណ្ណោះ!');
                }

                $returnTarget = User::with('position')->findOrFail($requestedReturnToId);
                $returnTargetLevel = $returnTarget->position ? (int) $returnTarget->position->level : 99;
                if ((int) $returnTarget->id !== (int) $response->drafted_by && $returnTargetLevel <= $viewerPosLevel) {
                    abort(422, 'អាចបញ្ជូនត្រឡប់បានតែទៅកាន់អ្នករៀបចំដើម ឬថ្នាក់ក្រោមដែលធ្លាប់ឆ្លងប៉ុណ្ណោះ!');
                }

                $viewerStage = match (true) {
                    $viewerPosLevel === 1 => 'DG',
                    $viewerPosLevel === 2 => 'LEADERSHIP',
                    $viewerPosLevel <= 5 => 'DEPARTMENT',
                    default => 'OFFICE',
                };

                $targetStage = match (true) {
                    $returnTargetLevel === 1 => 'DG',
                    $returnTargetLevel === 2 => 'LEADERSHIP',
                    $returnTargetLevel <= 5 => 'DEPARTMENT',
                    default => 'OFFICE',
                };

                $response->update([
                    'current_approver_id' => $returnTarget->id,
                    'current_stage' => $targetStage,
                    'status' => 'RETURNED',
                ]);
                $response->attachedLetters()->update([
                    'current_approver_id' => $returnTarget->id,
                    'current_stage' => $targetStage,
                    'status' => 'RETURNED',
                ]);

                // ប្រសិនបើថ្នាក់ដឹកនាំបញ្ជូនត្រឡប់ដោយសរសេរតែមតិយោបល់ (មិនបានគូសប៊ិកលើ PDF) ក៏នៅតែកត់ត្រាកំណែ PDF ពេលបញ្ជូនត្រឡប់ទុកសម្រាប់ផ្ទៀងផ្ទាត់នៅជុំថ្មី
                if (!$request->hasFile('annotated_file') && $response->file_path) {
                    $this->ensureCurrentFileArchived($response, $viewer);
                    $currentRound = $this->getCurrentRoundNumber($response);
                    $latestRevNum = \App\Models\InboundDocumentResponseRevision::where('response_id', $response->id)->max('revision_number') ?: 1;
                    $roleLabel = ($isDg ? 'ឯកឧត្តមអគ្គនាយក' : 'ថ្នាក់ដឹកនាំ');
                    $viewerName = $viewer->name_kh ?: $viewer->name;
                    $returnNoteSnippet = trim((string) $comment);
                    \App\Models\InboundDocumentResponseRevision::create([
                        'response_id' => $response->id,
                        'user_id' => $viewer->id,
                        'revision_number' => $latestRevNum + 1,
                        'title' => $response->title,
                        'header_organization' => $response->header_organization,
                        'reference_note' => $response->reference_note,
                        'content' => null,
                        'sign_title' => $response->sign_title,
                        'sign_name' => $response->sign_name,
                        'change_summary' => "{$roleLabel} ({$viewerName}) បានបញ្ជូនត្រឡប់ដើម្បីកែសម្រួល" . ($returnNoteSnippet !== '' ? " ៖ {$returnNoteSnippet}" : ''),
                        'file_path' => $response->file_path,
                        'file_name' => $response->file_name,
                        'revision_type' => 'RETURN_MARKUP',
                        'round_number' => $currentRound,
                    ]);
                }

                InboundDocumentResponseApproval::create([
                    'response_id' => $response->id,
                    'user_id' => $viewer->id,
                    'action' => 'RETURN',
                    'stage' => $viewerStage,
                    'comment' => trim((string) $comment),
                    'forwarded_to_id' => $returnTarget->id,
                ]);

                if ($response->inbound_document_id) {
                    $responseTypeKh = match ($response->response_type) {
                        'SUBMISSION_NOTE' => 'កំណត់បង្ហាញ',
                        'LETTER' => 'លិខិត',
                        default => 'របាយការណ៍',
                    };
                    InboundDocumentMovement::create([
                        'inbound_document_id' => $response->inbound_document_id,
                        'user_id' => $viewer->id,
                        'action' => 'RESPONSE_RETURNED',
                        'comment' => "បានបញ្ជូន{$responseTypeKh} ត្រឡប់ទៅកាន់ " . ($returnTarget->name_kh ?? $returnTarget->name) . " វិញដើម្បីកែសម្រួល" . ($comment ? " ៖ «{$comment}»" : ""),
                    ]);
                }

                $this->telegram->notifyResponseReturned($response, $viewer, $returnTarget, $comment);
            } elseif ($action === 'DG_APPROVE') {
                if (!$isDg) {
                    abort(403, 'មានតែឯកឧត្តមអគ្គនាយកទេ ទើបមានសិទ្ធិឯកភាពលើលិខិតឆ្លើយតបនេះបាន!');
                }

                $response->attachedLetters()->update([
                    'status' => 'APPROVED_BY_DG',
                    'approved_by' => $viewer->id,
                    'approved_at' => Carbon::now(),
                ]);

                if ($viewer->signature_image) {
                    $sigUrl = asset('storage/' . $viewer->signature_image);
                    $sigHtml = '<div class="digital-signature-placeholder" data-role="dg-signature" style="min-height:68px;margin:4px 0;display:flex;align-items:center;justify-content:center;"><img src="' . $sigUrl . '" style="max-height:80px;max-width:170px;object-fit:contain;" alt="ហត្ថលេខា" /></div>';
                    if ($response->response_type === 'LETTER' && str_contains($response->content ?? '', 'data-role="dg-signature"')) {
                        $response->content = preg_replace('/<div class="digital-signature-placeholder"[^>]*data-role="dg-signature"[^>]*>.*?<\/div>/s', $sigHtml, $response->content);
                        $response->save();
                    }
                    foreach ($response->attachedLetters as $attLetter) {
                        if (str_contains($attLetter->content ?? '', 'data-role="dg-signature"')) {
                            $attLetter->content = preg_replace('/<div class="digital-signature-placeholder"[^>]*data-role="dg-signature"[^>]*>.*?<\/div>/s', $sigHtml, $attLetter->content);
                            $attLetter->save();
                        }
                    }
                }
                $response->update([
                    'status' => 'APPROVED_BY_DG',
                    'current_stage' => 'COMPLETED',
                    'approved_at' => Carbon::now(),
                    'approved_by' => $viewer->id,
                    'current_approver_id' => null,
                ]);

                InboundDocumentResponseApproval::create([
                    'response_id' => $response->id,
                    'user_id' => $viewer->id,
                    'action' => 'DG_APPROVE',
                    'stage' => 'COMPLETED',
                    'comment' => $comment ?: "ឯកឧត្តមអគ្គនាយកបានពិនិត្យ និងឯកភាព" . ($response->response_number ? " (លេខចេញ៖ {$response->response_number})" : ""),
                ]);

                // IF LINKED TO INBOUND DOCUMENT: AUTO COMPLETE THE INBOUND DOCUMENT
                $linkedDoc = null;
                if ($response->inbound_document_id) {
                    $linkedDoc = InboundDocument::find($response->inbound_document_id);
                    if ($linkedDoc && $linkedDoc->status !== 'COMPLETED') {
                        $linkedDoc->update([
                            'status' => 'COMPLETED',
                            'completed_at' => Carbon::now(),
                        ]);

                        InboundDocumentMovement::create([
                            'inbound_document_id' => $linkedDoc->id,
                            'user_id' => $viewer->id,
                            'action' => 'COMPLETED',
                            'from_status' => $linkedDoc->status,
                            'to_status' => 'COMPLETED',
                            'comment' => "ឯកឧត្តមអគ្គនាយកបានឯកភាពលើលិខិតឆ្លើយតប" . ($response->response_number ? " លេខ {$response->response_number}" : "") . "។ ឯកសារត្រូវបានបញ្ចប់ជាស្ថាពរ។",
                        ]);
                    }
                }

                // Always notify drafter on DG approval (works for BOTH linked & standalone outbound documents!)
                $this->telegram->notifyResponseApproved($response, $viewer, $linkedDoc);
            } elseif ($action === 'HOLD') {
                $response->update([
                    'status' => 'UNDER_REVIEW',
                    'current_approver_id' => $viewer->id,
                ]);

                InboundDocumentResponseApproval::create([
                    'response_id' => $response->id,
                    'user_id' => $viewer->id,
                    'action' => 'EDIT',
                    'stage' => $response->current_stage,
                    'comment' => $comment ?: "បានកត់ត្រាមតិយោបល់ និងរក្សាទុកក្នុងដៃសិន",
                    'forwarded_to_id' => $viewer->id,
                ]);
            }

            $successMsg = ($action === 'HOLD') 
                ? 'បានរក្សាទុកមតិយោបល់ និងខ្លឹមសារក្នុងដៃដោយជោគជ័យ! លោកអ្នកអាចចារឆ្លងទៅថ្នាក់លើនៅពេលក្រោយ។' 
                : 'បានអនុវត្តសកម្មភាពពិនិត្យឆ្លងដោយជោគជ័យ!';

            return response()->json([
                'message' => $successMsg,
                'data' => $response->fresh(['draftedByUser', 'currentApprover', 'inboundDocument', 'approvals.user', 'approvals.forwardedTo']),
            ]);
        });
    }

    /**
     * 7. ទាញយកការដាក់ស្នើមកវិញ (Recall Response Draft)
     */
    public function recall($id, Request $request)
    {
        $viewer = $request->user();
        $response = InboundDocumentResponse::findOrFail($id);

        $isAdmin = (strtoupper($viewer->level ?? '') === 'ADMIN');
        $isDrafter = ((int) $response->drafted_by === (int) $viewer->id);
        
        // Requirement 5: When submitted to superiors (UNDER_REVIEW), drafter cannot recall it;
        // only Admin can recall with audit reason, or wait for leader to return it.
        if ($isDrafter && !$isAdmin) {
            return response()->json(['message' => 'ឯកសារត្រូវបានបញ្ជូនទៅថ្នាក់លើរួចហើយ មិនអាចទាញយកមកវិញបានទេ លុះត្រាតែថ្នាក់ដឹកនាំបញ្ជូនត្រឡប់មកវិញ!'], 403);
        }
        if (!$isAdmin) {
            return response()->json(['message' => 'លោកអ្នកមិនមានសិទ្ធិទាញយកលិខិតនេះមកវិញឡើយ!'], 403);
        }

        if ($response->status !== 'UNDER_REVIEW') {
            return response()->json(['message' => 'អាចទាញយកមកវិញបានតែលិខិតដែលកំពុងស្ថិតក្នុងការពិនិត្យប៉ុណ្ណោះ!'], 400);
        }

        if ($response->number_seq !== null) {
            return response()->json(['message' => 'មិនអាចទាញយកឯកសារដែលបានចុះលេខផ្លូវការរួចហើយត្រឡប់ទៅជាសេចក្តីព្រាង (DRAFT) វិញបានឡើយ!'], 409);
        }

        // If admin is recalling on behalf of drafter, require audit reason
        if ($isAdmin && !$isDrafter) {
            $validator = Validator::make($request->all(), [
                'reason' => 'required|string|min:5',
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'message' => $validator->errors()->first(),
                    'errors' => $validator->errors(),
                ], 422);
            }
            $viewerName = $viewer->name_kh ?: $viewer->name;
            $auditComment = "Admin ({$viewerName}) បានទាញយកលិខិតមកវិញដោយមូលហេតុ៖ " . $request->input('reason');
        } else {
            $auditComment = 'បានទាញយកសេចក្តីព្រាងមកវិញដើម្បីកែសម្រួលឡើងវិញ';
        }

        DB::transaction(function () use ($viewer, $response, $auditComment) {
            $response->update([
                'status' => 'DRAFT',
                'current_approver_id' => $response->drafted_by,
            ]);

            InboundDocumentResponseApproval::create([
                'response_id' => $response->id,
                'user_id' => $viewer->id,
                'action' => 'RECALL',
                'stage' => 'OFFICE',
                'comment' => $auditComment,
                'forwarded_to_id' => $response->drafted_by,
            ]);
        });

        return response()->json([
            'message' => 'បានទាញយកលិខិតមកវិញដោយជោគជ័យ!',
            'data' => $response->fresh(),
        ]);
    }

    /**
     * Admin Reassign Response to another approver (Requires audit reason)
     */
    public function reassign($id, Request $request)
    {
        $viewer = $request->user();
        $isAdmin = (strtoupper($viewer->level ?? '') === 'ADMIN');
        if (!$isAdmin) {
            return response()->json(['message' => 'មានតែ Admin ប៉ុណ្ណោះដែលអាចចាត់តាំងអ្នកពិនិត្យឡើងវិញបាន!'], 403);
        }

        $response = InboundDocumentResponse::findOrFail($id);
        if ($response->status !== 'UNDER_REVIEW') {
            return response()->json(['message' => 'អាចចាត់តាំងឡើងវិញបានតែឯកសារដែលកំពុងស្ថិតក្រោមការពិនិត្យប៉ុណ្ណោះ!'], 400);
        }

        $validator = Validator::make($request->all(), [
            'target_user_id' => 'required|exists:users,id',
            'reason' => 'required|string|min:5',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $targetUser = User::findOrFail($request->input('target_user_id'));
        $viewerName = $viewer->name_kh ?: $viewer->name;
        $targetName = $targetUser->name_kh ?: $targetUser->name;
        $reason = $request->input('reason');

        DB::transaction(function () use ($response, $viewer, $targetUser, $viewerName, $targetName, $reason) {
            $response->update([
                'current_approver_id' => $targetUser->id,
            ]);

            InboundDocumentResponseApproval::create([
                'response_id' => $response->id,
                'user_id' => $viewer->id,
                'action' => 'FORWARD',
                'stage' => $response->current_stage,
                'forwarded_to_id' => $targetUser->id,
                'comment' => "Admin ({$viewerName}) បានចាត់តាំងអ្នកពិនិត្យឡើងវិញទៅកាន់ {$targetName} ដោយមូលហេតុ៖ {$reason}",
            ]);
        });

        return response()->json([
            'message' => 'បានចាត់តាំងអ្នកពិនិត្យឡើងវិញដោយជោគជ័យ!',
            'data' => $response->fresh(['currentApprover']),
        ]);
    }

    /**
     * 8. លុបឯកសារចេញ (Delete Draft / Numbered Document by Department Director before DG Approval)
     */
    public function destroy($id, Request $request)
    {
        $viewer = $request->user();
        $response = InboundDocumentResponse::with('draftedByUser:id,department_id')->findOrFail($id);

        $isAdmin = (strtoupper($viewer->level ?? '') === 'ADMIN');
        $viewerPosLevel = $viewer->position ? (int) $viewer->position->level : 99;
        $isDeptDirectorOrHigher = ($viewerPosLevel <= 4) || (strtoupper($viewer->level ?? '') === 'DIRECTOR') || $isAdmin;
        $isDrafter = ((int) $response->drafted_by === (int) $viewer->id);
        $isSameDept = !empty($viewer->department_id) && (
            (int) $response->department_id === (int) $viewer->department_id
            || (int) ($response->draftedByUser?->department_id) === (int) $viewer->department_id
        );
        $isSameDeptDirector = $isDeptDirectorOrHigher && $isSameDept;

        $isApprovedByDg = ($response->status === 'APPROVED_BY_DG')
            || ($response->approved_at !== null)
            || ($response->current_stage === 'COMPLETED');

        if ($isApprovedByDg) {
            return response()->json(['message' => 'មិនអាចលុបឯកសារដែលឯកឧត្តមអគ្គនាយកបានឯកភាព (Approve) រួចហើយបានឡើយ!'], 409);
        }

        if ($response->status === 'CANCELLED') {
            return response()->json(['message' => 'មិនអាចលុបឯកសារដែលត្រូវបានបោះបង់ (CANCELLED) រួចហើយបានឡើយ!'], 409);
        }

        // Requirement 5: Drafter can delete only when in DRAFT (or RETURNED by leader).
        // Once submitted to superiors (UNDER_REVIEW), drafter cannot delete!
        if ($response->status === 'UNDER_REVIEW' && $isDrafter && !$isAdmin) {
            return response()->json(['message' => 'ឯកសារត្រូវបានបញ្ជូនទៅថ្នាក់លើរួចហើយ មិនអាចលុបបានទេ លុះត្រាតែថ្នាក់ដឹកនាំបញ្ជូនត្រឡប់មកវិញ!'], 403);
        }

        $hasDirectorSigned = DocumentNumberService::hasDepartmentDirectorSigned($response);

        if ($hasDirectorSigned) {
            // Once Director signed, only Department Director and above or Admin can delete
            if (!$isDeptDirectorOrHigher) {
                return response()->json(['message' => 'មិនអាចលុបឯកសារបានទេ ដោយសារប្រធាននាយកដ្ឋានបានចុះហត្ថលេខារួចហើយ (អនុញ្ញាតតែចាប់ពីប្រធាននាយកដ្ឋានឡើងទៅ)!'], 403);
            }
        } else {
            // Before Director signed: Drafter, Admin, or Dept Director can delete
            if (!$isDrafter && !$isAdmin && !$isSameDeptDirector && !$isDeptDirectorOrHigher) {
                return response()->json(['message' => 'លោកអ្នកមិនមានសិទ្ធិលុបលិខិតនេះឡើយ!'], 403);
            }
        }

        $pathsToDelete = $response->revisions()
            ->whereNotNull('file_path')
            ->pluck('file_path')
            ->push($response->file_path)
            ->filter()
            ->unique()
            ->values();

        foreach ($pathsToDelete as $p) {
            if (StorageService::exists($p)) {
                StorageService::delete($p);
            }
        }

        $linkedInboundIdsToCheck = $response->linkedInboundDocuments()->pluck('inbound_documents.id')->all();
        if ($response->inbound_document_id && !in_array((int) $response->inbound_document_id, $linkedInboundIdsToCheck, true)) {
            $linkedInboundIdsToCheck[] = (int) $response->inbound_document_id;
        }

        // Cascade delete child attached letters, approvals, revisions, opinion placements
        $response->attachedLetters()->delete();
        $response->approvals()->delete();
        $response->revisions()->delete();
        $response->opinionPlacements()->delete();
        $response->linkedInboundDocuments()->detach();
        $response->delete();

        // Resync counter with remaining active responses
        $unitType = $response->issuing_unit_type ?? 'DEPARTMENT';
        $unitId = (int) ($response->issuing_unit_id ?: ($response->department_id ?: 1));
        $year = (int) ($response->number_year ?: Carbon::now('Asia/Phnom_Penh')->year);
        $respType = $response->response_type ?? 'REPORT';
        DocumentNumberService::resyncCounter($unitType, $unitId, $year, $respType);

        // If this response was linked to inbound document(s), update status if no other active responses exist
        foreach ($linkedInboundIdsToCheck as $inDocId) {
            $remainingCount = InboundDocumentResponse::where(function ($q) use ($inDocId) {
                $q->where('inbound_document_id', $inDocId)
                  ->orWhereHas('linkedInboundDocuments', fn($lq) => $lq->where('inbound_documents.id', $inDocId));
            })->count();
            if ($remainingCount === 0) {
                $inboundDoc = \App\Models\InboundDocument::find($inDocId);
                if ($inboundDoc && in_array($inboundDoc->status, ['IN_RESPONSE', 'IN_RESPONSE_PROGRESS'])) {
                    $inboundDoc->update(['status' => 'DOING']);
                }
            }
        }

        return response()->json(['message' => 'បានលុបឯកសារចេញដោយជោគជ័យ!']);
    }

    /**
     * 9. Download Attachment File
     */
    public function downloadFile($id, Request $request)
    {
        $viewer = $request->user();
        if (!$viewer) {
            return response()->json(['message' => 'សូមចូលប្រព័ន្ធជាមុនសិន!'], 401);
        }

        $checkQuery = InboundDocumentResponse::where('id', $id);
        $this->scopeAccessibleByViewer($checkQuery, $viewer);
        if (!$checkQuery->exists()) {
            return response()->json(['message' => 'លោកអ្នកមិនមានសិទ្ធិទាញយកឯកសារនេះឡើយ!'], 403);
        }

        $response = InboundDocumentResponse::findOrFail($id);
        if (!$response->file_path || !StorageService::exists($response->file_path)) {
            return response()->json(['message' => 'រកមិនឃើញឯកសារភ្ជាប់ឡើយ!'], 404);
        }
        return StorageService::download($response->file_path, $response->file_name ?: 'attachment');
    }

    /**
     * 10. View Attachment File (Inline)
     */
    public function viewFile($id, Request $request)
    {
        $viewer = $request->user();
        if (!$viewer) {
            return response()->json(['message' => 'សូមចូលប្រព័ន្ធជាមុនសិន!'], 401);
        }

        $checkQuery = InboundDocumentResponse::where('id', $id);
        $this->scopeAccessibleByViewer($checkQuery, $viewer);
        if (!$checkQuery->exists()) {
            return response()->json(['message' => 'លោកអ្នកមិនមានសិទ្ធិមើលឯកសារនេះឡើយ!'], 403);
        }

        $response = InboundDocumentResponse::findOrFail($id);
        if (!$response->file_path || !StorageService::exists($response->file_path)) {
            return response()->json(['message' => 'រកមិនឃើញឯកសារភ្ជាប់ឡើយ!'], 404);
        }
        return StorageService::response($response->file_path, $response->file_name);
    }

    /**
     * 10B. View a Specific Archived Revision PDF File (Inline)
     */
    public function viewRevisionFile($id, $revisionId, Request $request)
    {
        $viewer = $request->user();
        if (!$viewer) {
            return response()->json(['message' => 'សូមចូលប្រព័ន្ធជាមុនសិន!'], 401);
        }

        $checkQuery = InboundDocumentResponse::where('id', $id);
        $this->scopeAccessibleByViewer($checkQuery, $viewer);
        if (!$checkQuery->exists()) {
            return response()->json(['message' => 'លោកអ្នកមិនមានសិទ្ធិមើលឯកសារនេះឡើយ!'], 403);
        }

        $revision = \App\Models\InboundDocumentResponseRevision::where('response_id', $id)
            ->where('id', $revisionId)
            ->firstOrFail();

        if (!$revision->file_path || !StorageService::exists($revision->file_path)) {
            return response()->json(['message' => 'រកមិនឃើញឯកសារ PDF សម្រាប់កំណែនេះឡើយ!'], 404);
        }

        return StorageService::response($revision->file_path, $revision->file_name ?: "revision_{$revision->revision_number}.pdf");
    }

    /**
     * 10C. Download a Specific Archived Revision PDF File
     */
    public function downloadRevisionFile($id, $revisionId, Request $request)
    {
        $viewer = $request->user();
        if (!$viewer) {
            return response()->json(['message' => 'សូមចូលប្រព័ន្ធជាមុនសិន!'], 401);
        }

        $checkQuery = InboundDocumentResponse::where('id', $id);
        $this->scopeAccessibleByViewer($checkQuery, $viewer);
        if (!$checkQuery->exists()) {
            return response()->json(['message' => 'លោកអ្នកមិនមានសិទ្ធិទាញយកឯកសារនេះឡើយ!'], 403);
        }

        $revision = \App\Models\InboundDocumentResponseRevision::where('response_id', $id)
            ->where('id', $revisionId)
            ->firstOrFail();

        if (!$revision->file_path || !StorageService::exists($revision->file_path)) {
            return response()->json(['message' => 'រកមិនឃើញឯកសារ PDF សម្រាប់កំណែនេះឡើយ!'], 404);
        }

        return StorageService::download($revision->file_path, $revision->file_name ?: "revision_{$revision->revision_number}.pdf");
    }

    /**
     * Calculate current approval round number (Round 1 initially; increments after each RETURN).
     */
    private function getCurrentRoundNumber(InboundDocumentResponse $response): int
    {
        $returnCount = (int) $response->approvals()->where('action', 'RETURN')->count();
        return $returnCount + 1;
    }

    /**
     * Ensure the current active PDF file on $response is recorded on at least one revision row
     * before replacing $response->file_path (critical for backwards-compatibility with legacy docs).
     */
    private function ensureCurrentFileArchived(InboundDocumentResponse $response, User $fallbackUser): void
    {
        if (!$response->file_path) {
            return;
        }

        $alreadyArchived = \App\Models\InboundDocumentResponseRevision::where('response_id', $response->id)
            ->where('file_path', $response->file_path)
            ->exists();

        if ($alreadyArchived) {
            return;
        }

        $latestRev = \App\Models\InboundDocumentResponseRevision::where('response_id', $response->id)
            ->orderByDesc('revision_number')
            ->first();

        if ($latestRev && empty($latestRev->file_path)) {
            $latestRev->file_path = $response->file_path;
            $latestRev->file_name = $response->file_name;
            if (empty($latestRev->revision_type)) {
                $latestRev->revision_type = ($response->status === 'RETURNED') ? 'RETURN_MARKUP' : 'INITIAL';
            }
            $latestRev->save();
            return;
        }

        $nextRevNum = ($latestRev?->revision_number ?: 0) + 1;
        \App\Models\InboundDocumentResponseRevision::create([
            'response_id' => $response->id,
            'user_id' => $response->drafted_by ?: $fallbackUser->id,
            'revision_number' => $nextRevNum,
            'title' => $response->title,
            'header_organization' => $response->header_organization,
            'reference_note' => $response->reference_note,
            'content' => null,
            'sign_title' => $response->sign_title,
            'sign_name' => $response->sign_name,
            'change_summary' => ($response->status === 'RETURNED')
                ? 'កំណែ PDF មុនពេលកែសម្រួល (ឯកសារដែលបានបញ្ជូនត្រឡប់)'
                : 'កំណែ PDF ដើម (Archived Baseline)',
            'file_path' => $response->file_path,
            'file_name' => $response->file_name,
            'revision_type' => ($response->status === 'RETURNED') ? 'RETURN_MARKUP' : 'INITIAL',
            'round_number' => max(1, $this->getCurrentRoundNumber($response) - ($response->status === 'RETURNED' ? 1 : 0)),
        ]);
    }

    /**
     * Admin Cancel Response (Preserves sequence number and audit history)
     */
    public function cancel($id, Request $request)
    {
        $viewer = $request->user();
        $isAdmin = (strtoupper($viewer->level ?? '') === 'ADMIN');
        if (!$isAdmin) {
            return response()->json(['message' => 'មានតែ Admin ប៉ុណ្ណោះដែលអាចលុបចោលឯកសារផ្លូវការបាន!'], 403);
        }

        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|min:5',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $response = InboundDocumentResponse::findOrFail($id);

        return DB::transaction(function () use ($response, $viewer, $request) {
            $viewerName = $viewer->name_kh ?: $viewer->name;
            $reason = $request->input('reason');
            $numLabel = $response->response_number ? "លេខ «{$response->response_number}» " : '';

            $response->update([
                'status' => 'CANCELLED',
                'current_approver_id' => null,
            ]);

            InboundDocumentResponseApproval::create([
                'response_id' => $response->id,
                'user_id' => $viewer->id,
                'action' => 'CANCEL',
                'stage' => $response->current_stage,
                'comment' => "Admin ({$viewerName}) បានលុបចោលឯកសារ {$numLabel}ដោយមូលហេតុ៖ {$reason}",
            ]);

            return response()->json([
                'message' => 'បានលុបចោលឯកសារដោយជោគជ័យ និងរក្សាលេខលំដាប់ឯកសារ!',
                'data' => $response->fresh(),
            ]);
        });
    }

    /**
     * Scope: ឯកសារចេញដែលអាចមើលឃើញដោយអ្នកប្រើប្រាស់ ស្របតាម DocumentWorkflowConfig (View Type)
     */
    protected function scopeAccessibleByViewer($query, User $viewer)
    {
        return $query->accessibleByViewer($viewer);
    }

    /**
     * Sync attached draft letters with parent response
     */
    protected function syncAttachedLetters(InboundDocumentResponse $parent, array $attachedLetters, User $actor, ?string $status = null, ?int $approverId = null): void
    {
        $existingIds = [];
        foreach ($attachedLetters as $att) {
            if (!is_array($att)) continue;
            $attId = isset($att['id']) ? (int) $att['id'] : null;
            $letterData = [
                'parent_id' => $parent->id,
                'inbound_document_id' => $parent->inbound_document_id,
                'response_type' => 'LETTER',
                'title' => $att['title'] ?? ($parent->title . ' (លិខិត)'),
                'content' => $att['content'] ?? '',
                'body_html' => $att['body_html'] ?? null,
                'recipient_type' => $att['recipient_type'] ?? 'EXTERNAL',
                'recipient_text' => $att['recipient_text'] ?? null,
                'reference_note' => $att['reference_note'] ?? null,
                'format_version' => 2,
                'status' => $status ?? $parent->status,
                'current_stage' => $parent->current_stage,
                'current_approver_id' => $approverId !== null ? $approverId : $parent->current_approver_id,
                'drafted_by' => $parent->drafted_by,
                'department_id' => $parent->department_id,
                'office_id' => $parent->office_id,
                'issuing_unit_type' => $parent->issuing_unit_type,
                'issuing_unit_id' => $parent->issuing_unit_id,
            ];
            if ($attId && $existing = InboundDocumentResponse::where('parent_id', $parent->id)->find($attId)) {
                $existing->update($letterData);
                $existingIds[] = $existing->id;
            } else {
                $newLetter = InboundDocumentResponse::create($letterData);
                $existingIds[] = $newLetter->id;
            }
        }
        if (in_array($parent->status, ['DRAFT', 'RETURNED'])) {
            InboundDocumentResponse::where('parent_id', $parent->id)
                ->whereNotIn('id', $existingIds)
                ->delete();
        }
    }
}
