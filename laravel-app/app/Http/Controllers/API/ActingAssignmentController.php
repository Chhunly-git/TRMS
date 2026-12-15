<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\ActingAssignment;
use App\Models\User;
use App\Services\ActingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

/**
 * ការធ្វើការជំនួស (Acting / Handover)
 * - កំណត់ដោយ Admin ឬមន្ត្រីដែលមានសិទ្ធិ Workflow Setup ប៉ុណ្ណោះ
 * - មន្ត្រីម្នាក់ៗមើលឃើញបញ្ជីអ្នកដែលខ្លួនកំពុងធ្វើការជំនួស (mine)
 */
class ActingAssignmentController extends Controller
{
    protected function canManage(Request $request): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }
        if ($user->isAdminAccount() || $user->hasPermission('workflow-setup')) {
            return true;
        }
        $isDg = ($user->position && (int) $user->position->level === 1);

        return $isDg && $user->permissions === null;
    }

    private function userColumns(): array
    {
        return [
            'actingUser:id,name,name_kh,position_id,department_id,office_id',
            'actingUser.position:id,title_kh,level',
            'principalUser:id,name,name_kh,position_id,department_id,office_id',
            'principalUser.position:id,title_kh,level',
            'createdByUser:id,name,name_kh',
        ];
    }

    public function index(Request $request): JsonResponse
    {
        if (! $this->canManage($request)) {
            return response()->json(['success' => false, 'message' => 'លោកអ្នកមិនមានសិទ្ធិកំណត់ការធ្វើការជំនួសឡើយ!'], 403);
        }

        $status = $request->input('status', 'current'); // current | all
        $query = ActingAssignment::with($this->userColumns())->orderByDesc('id');
        if ($status === 'current') {
            $query->whereNull('revoked_at')
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
        }

        return response()->json([
            'success' => true,
            'message' => 'ទាញយកបញ្ជីការធ្វើការជំនួសបានជោគជ័យ',
            'data' => $query->limit(500)->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->canManage($request)) {
            return response()->json(['success' => false, 'message' => 'លោកអ្នកមិនមានសិទ្ធិកំណត់ការធ្វើការជំនួសឡើយ!'], 403);
        }

        $validator = Validator::make($request->all(), [
            'acting_user_id' => 'required|integer|exists:users,id',
            'principal_user_id' => 'required|integer|exists:users,id|different:acting_user_id',
            'starts_at' => 'required|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'note' => 'nullable|string|max:1000',
        ], [
            'principal_user_id.different' => 'មិនអាចកំណត់ឱ្យមន្ត្រីធ្វើការជំនួសខ្លួនឯងបានទេ!',
            'ends_at.after_or_equal' => 'កាលបរិច្ឆេទបញ្ចប់ត្រូវតែនៅក្រោយកាលបរិច្ឆេទចាប់ផ្តើម!',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $actingId = (int) $request->input('acting_user_id');
        $principalId = (int) $request->input('principal_user_id');
        $users = User::whereIn('id', [$actingId, $principalId])->get()->keyBy('id');

        // Admin accounts manage the system only and must never act as approver/DG
        if ($users->contains(fn ($u) => $u->isAdminAccount())) {
            return response()->json(['success' => false, 'message' => 'គណនី Admin មិនអាចធ្វើការជំនួស ឬត្រូវបានជំនួសបានទេ!'], 422);
        }

        if (ActingService::wouldCreateCycle($actingId, $principalId)) {
            return response()->json(['success' => false, 'message' => 'មិនអាចកំណត់បានទេ ព្រោះមន្ត្រីទាំងពីរកំពុងធ្វើការជំនួសគ្នាទៅវិញទៅមក!'], 422);
        }

        $item = ActingAssignment::create([
            'acting_user_id' => $actingId,
            'principal_user_id' => $principalId,
            'starts_at' => Carbon::parse($request->input('starts_at')),
            'ends_at' => $request->filled('ends_at') ? Carbon::parse($request->input('ends_at'))->endOfDay() : null,
            'note' => $request->input('note'),
            'created_by' => $request->user()->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'បានកំណត់ការធ្វើការជំនួសដោយជោគជ័យ!',
            'data' => $item->load($this->userColumns()),
        ], 201);
    }

    public function revoke($id, Request $request): JsonResponse
    {
        if (! $this->canManage($request)) {
            return response()->json(['success' => false, 'message' => 'លោកអ្នកមិនមានសិទ្ធិកំណត់ការធ្វើការជំនួសឡើយ!'], 403);
        }

        $item = ActingAssignment::findOrFail($id);
        if ($item->revoked_at === null) {
            $item->update(['revoked_at' => now(), 'revoked_by' => $request->user()->id]);
        }

        return response()->json([
            'success' => true,
            'message' => 'បានបញ្ចប់ការធ្វើការជំនួសដោយជោគជ័យ!',
            'data' => $item->fresh()->load($this->userColumns()),
        ]);
    }

    /**
     * Users the logged-in officer can currently act for (direct and chained).
     */
    public function mine(Request $request): JsonResponse
    {
        $principals = ActingService::principalsFor($request->user())->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'name_kh' => $u->name_kh,
            'name_en' => $u->name_en,
            'level' => $u->level,
            'department_id' => $u->department_id,
            'office_id' => $u->office_id,
            'position_id' => $u->position_id,
            'department' => $u->department,
            'office' => $u->office,
            'position' => $u->position,
            'permissions' => $u->permissions,
        ])->values();

        return response()->json([
            'success' => true,
            'message' => 'ទាញយកបញ្ជីការធ្វើការជំនួសបានជោគជ័យ',
            'data' => $principals,
        ]);
    }
}
