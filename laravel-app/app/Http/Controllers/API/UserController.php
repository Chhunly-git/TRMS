<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\CreateUserRequest;
use App\Http\Requests\User\DeleteUserRequest;
use App\Http\Requests\User\GetUserRequest;
use App\Http\Requests\User\ReadUserRequest;
use App\Http\Requests\User\ToggleUserStatusRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Resources\User\UserResource;
use App\Models\Department;
use App\Models\Office;
use App\Models\Position;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use App\Services\StorageService;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function getUsers(GetUserRequest $request)
    {
        $keyword = $request->input('keyword', null);
        $perPage = $request->input('per_page', 15);
        $page = $request->input('page', 1);
        $currentUser = $request->user();
        $isCurrentAdmin = $currentUser && $currentUser->isAdminAccount();
        $levelFilter = strtoupper(trim((string) $request->input('level', 'USER')));

        $query = User::with(['department', 'office', 'position']);

        // ញែកបញ្ជីគណនី ADMIN ដាច់ពីបញ្ជីមន្ត្រី (USER)
        if ($levelFilter === 'ADMIN') {
            if ($isCurrentAdmin) {
                $query->admins();
            } else {
                $query->whereRaw('1 = 0');
            }
        } elseif ($levelFilter === 'ALL' && $isCurrentAdmin) {
            // អនុញ្ញាតឱ្យ Admin ជ្រើសមើលទាំងអស់ បើចង់បាន
        } else {
            // លំនាំដើម៖ បង្ហាញតែមន្ត្រី (USER) ប៉ុណ្ណោះ មិនរាប់បញ្ចូល Admin
            $query->officers();
        }

        $users = $query
            ->when($keyword, function ($query, $keyword) {
                $query->where(function ($q) use ($keyword) {
                    $q->where('name_kh', 'like', "%{$keyword}%")
                      ->orWhere('name_en', 'like', "%{$keyword}%")
                      ->orWhere('name', 'like', "%{$keyword}%")
                      ->orWhere('employee_code', 'like', "%{$keyword}%")
                      ->orWhere('email', 'like', "%{$keyword}%")
                      ->orWhere('phone', 'like', "%{$keyword}%");
                });
            })
            ->when($request->filled('employee_type'), fn($q) => $q->where('employee_type', $request->employee_type))
            ->when($request->filled('status'), function ($q) use ($request) {
                if ($request->status === 'ENABLED') {
                    return $q->whereIn('status', ['ENABLED', 'ACTIVE']);
                }
                return $q->where('status', $request->status);
            })
            ->when($request->filled('officer_status'), fn($q) => $q->where('officer_status', $request->officer_status))
            ->orderBy(Position::select('level')
            ->whereColumn('positions.id', 'users.position_id')
            ->limit(1), 
        'asc')
        
        // ២. តម្រៀបតាម Level របស់ User បន្តបន្ទាប់ (បើមាន)
        ->orderBy('level', 'asc')
            ->latest()
            ->orderBy('level', 'asc')
            ->paginate($perPage, ['*'], 'page', $page);

        // គណនាស្ថិតិចំនួនមន្ត្រីតាមស្ថានភាពនីមួយៗ (រាប់តែ USER/មន្ត្រី មិនរាប់ ADMIN)
        $officerStatusCounts = User::officers()
            ->select('officer_status', DB::raw('count(*) as total'))
            ->groupBy('officer_status')
            ->pluck('total', 'officer_status')
            ->toArray();

        return response([
            'success' => true,
            'users' => UserResource::collection($users),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
            ],
            'officer_status_counts' => [
                'ALL' => User::officers()->count(),
                'ACTIVE' => $officerStatusCounts['ACTIVE'] ?? 0,
                'RESIGNED' => $officerStatusCounts['RESIGNED'] ?? 0,
                'RETIRED' => $officerStatusCounts['RETIRED'] ?? 0,
                'TRANSFERRED' => $officerStatusCounts['TRANSFERRED'] ?? 0,
                'SUSPENDED' => $officerStatusCounts['SUSPENDED'] ?? 0,
                'OTHER' => $officerStatusCounts['OTHER'] ?? 0,
            ],
            'admin_count' => $isCurrentAdmin ? User::admins()->count() : 0,
        ], 200);
    }

    public function readUser(ReadUserRequest $request)
    {
        $user = User::with(['department', 'office', 'position', 'additionalPositions', 'outOfFrameworkStatuses', 'unpaidLeaves', 'publicWorkHistories', 'privateWorkHistories', 'userDecorations', 'disciplinaryActions', 'educations', 'languages', 'siblings', 'children'])
            ->where('id', $request->route('id'))
            ->firstOrFail();

        return response([
            'success' => true,
            'user' => new UserResource($user)
        ], 200);
    }

    public function createUser(CreateUserRequest $request)
    {
        try {
            DB::beginTransaction();

            $data = $request->except(['profile_image', 'national_id_file', 'passport_file']);

            $data['name'] = $request->name_kh ?? $request->name_en ?? 'System User';
            $data['level'] = (strtoupper($request->user()->level ?? '') === 'ADMIN') ? strtoupper($request->level ?? 'USER') : 'USER';
            $data['status'] = $request->status ?? 'ENABLED';

            // គណនី ADMIN គឺជាអ្នកគ្រប់គ្រងប្រព័ន្ធសុទ្ធសាធ (មិនភ្ជាប់អង្គភាព តួនាទី ឬអត្តលេខមន្ត្រីឡើយ)
            if ($data['level'] === 'ADMIN') {
                $data['department_id'] = null;
                $data['office_id'] = null;
                $data['position_id'] = null;
                $data['employee_code'] = null;
                $data['mef_card_number'] = null;
                $data['permissions'] = null;
            } elseif ($request->has('permissions')) {
                $perms = is_array($request->permissions) ? $request->permissions : json_decode($request->permissions, true);
                $data['permissions'] = is_array($perms) ? $perms : null;
            }

            if ($request->filled('password')) {
                $data['password'] = Hash::make($request->password);
            }

            // ✅ Upload រូបភាពចូល Storage Disk
            if ($request->hasFile('profile_image')) {
                $file = $request->file('profile_image');
                $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();

                // រក្សាទុកក្នុង users/profile-images
                StorageService::storeAs($file, 'users/profile-images', $filename);

                // រក្សាទុកចម្លងទៅ thumbnails ផងដែរ
                StorageService::storeAs($file, 'users/profile-images/thumbnails', $filename);

                $data['profile_image'] = 'users/profile-images/' . $filename;
            }

            // ✅ Upload ឯកសារអត្តសញ្ញាណបណ្ណ
            if ($request->hasFile('national_id_file')) {
                $file = $request->file('national_id_file');
                $filename = time() . '_nid_' . uniqid() . '.' . $file->getClientOriginalExtension();
                StorageService::storeAs($file, 'users/national-ids', $filename);
                $data['national_id_file'] = 'users/national-ids/' . $filename;
            }

            // ✅ Upload ឯកសារលិខិតឆ្លងដែន
            if ($request->hasFile('passport_file')) {
                $file = $request->file('passport_file');
                $filename = time() . '_passport_' . uniqid() . '.' . $file->getClientOriginalExtension();
                StorageService::storeAs($file, 'users/passports', $filename);
                $data['passport_file'] = 'users/passports/' . $filename;
            }

            $dateFields = [
                'dob', 'national_id_expired_date', 'passport_expired_date', 
                'first_service_date', 'first_appointment_date', 'current_appointment_date', 'current_position_date',
                'officer_status_date',
                'father_dob', 'mother_dob', 'spouse_dob'
            ];
            foreach ($dateFields as $f) {
                if (isset($data[$f]) && $data[$f] === '') {
                    $data[$f] = null;
                }
            }

            $user = User::create($data);
            
            if ($user->employee_type === 'CIVIL_SERVICE') {
                if ($request->filled('additional_positions')) {
                    $additionalPositions = json_decode($request->additional_positions, true);
                    if (is_array($additionalPositions)) {
                        $clean = array_map(function ($item) {
                            unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                            foreach (['date', 'start_date', 'end_date'] as $f) {
                                if (isset($item[$f]) && $item[$f] === '') { $item[$f] = null; }
                            }
                            return $item;
                        }, $additionalPositions);
                        $user->additionalPositions()->createMany($clean);
                    }
                }

                if ($request->filled('out_of_framework_statuses')) {
                    $outOfFramework = json_decode($request->out_of_framework_statuses, true);
                    if (is_array($outOfFramework)) {
                        $clean = array_map(function ($item) {
                            unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                            foreach (['date', 'start_date', 'end_date'] as $f) {
                                if (isset($item[$f]) && $item[$f] === '') { $item[$f] = null; }
                            }
                            return $item;
                        }, $outOfFramework);
                        $user->outOfFrameworkStatuses()->createMany($clean);
                    }
                }

                if ($request->filled('unpaid_leaves')) {
                    $unpaidLeaves = json_decode($request->unpaid_leaves, true);
                    if (is_array($unpaidLeaves)) {
                        $clean = array_map(function ($item) {
                            unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                            foreach (['date', 'start_date', 'end_date'] as $f) {
                                if (isset($item[$f]) && $item[$f] === '') { $item[$f] = null; }
                            }
                            return $item;
                        }, $unpaidLeaves);
                        $user->unpaidLeaves()->createMany($clean);
                    }
                }
            }
            
            if ($request->filled('public_work_histories')) {
                $publicWork = json_decode($request->public_work_histories, true);
                if (is_array($publicWork)) {
                    $clean = array_map(function ($item) {
                        unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                        foreach (['date', 'start_date', 'end_date'] as $f) {
                            if (isset($item[$f]) && $item[$f] === '') { $item[$f] = null; }
                        }
                        return $item;
                    }, $publicWork);
                    $user->publicWorkHistories()->createMany($clean);
                }
            }

            if ($request->filled('private_work_histories')) {
                $privateWork = json_decode($request->private_work_histories, true);
                if (is_array($privateWork)) {
                    $clean = array_map(function ($item) {
                        unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                        foreach (['date', 'start_date', 'end_date'] as $f) {
                            if (isset($item[$f]) && $item[$f] === '') { $item[$f] = null; }
                        }
                        return $item;
                    }, $privateWork);
                    $user->privateWorkHistories()->createMany($clean);
                }
            }

            if ($request->filled('user_decorations')) {
                $decorations = json_decode($request->user_decorations, true);
                if (is_array($decorations)) {
                    $clean = array_map(function ($item) {
                        unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                        foreach (['date', 'start_date', 'end_date'] as $f) {
                            if (isset($item[$f]) && $item[$f] === '') { $item[$f] = null; }
                        }
                        return $item;
                    }, $decorations);
                    $user->userDecorations()->createMany($clean);
                }
            }

            if ($request->filled('disciplinary_actions')) {
                $disciplines = json_decode($request->disciplinary_actions, true);
                if (is_array($disciplines)) {
                    $clean = array_map(function ($item) {
                        unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                        foreach (['date', 'start_date', 'end_date'] as $f) {
                            if (isset($item[$f]) && $item[$f] === '') { $item[$f] = null; }
                        }
                        return $item;
                    }, $disciplines);
                    $user->disciplinaryActions()->createMany($clean);
                }
            }

            if ($request->filled('user_educations')) {
                $educations = json_decode($request->user_educations, true);
                if (is_array($educations)) {
                    $clean = [];
                    foreach ($educations as $idx => $item) {
                        unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                        foreach (['date', 'start_date', 'end_date'] as $f) {
                            if (isset($item[$f]) && $item[$f] === '') { $item[$f] = null; }
                        }
                        if ($request->hasFile("education_file_{$idx}")) {
                            $file = $request->file("education_file_{$idx}");
                            $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                            StorageService::storeAs($file, 'users/educations', $filename);
                            $item['certificate_file'] = 'users/educations/' . $filename;
                        }
                        $clean[] = $item;
                    }
                    $user->educations()->createMany($clean);
                }
            }

            if ($request->filled('user_languages')) {
                $languages = json_decode($request->user_languages, true);
                if (is_array($languages)) {
                    $clean = array_map(function ($item) {
                        unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                        return $item;
                    }, $languages);
                    $user->languages()->createMany($clean);
                }
            }

            if ($request->filled('user_siblings')) {
                $siblings = json_decode($request->user_siblings, true);
                if (is_array($siblings)) {
                    $clean = array_map(function ($item) {
                        unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                        if (isset($item['dob']) && $item['dob'] === '') { $item['dob'] = null; }
                        return $item;
                    }, $siblings);
                    $user->siblings()->createMany($clean);
                }
            }

            if ($request->filled('user_children')) {
                $children = json_decode($request->user_children, true);
                if (is_array($children)) {
                    $clean = array_map(function ($item) {
                        unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                        if (isset($item['dob']) && $item['dob'] === '') { $item['dob'] = null; }
                        return $item;
                    }, $children);
                    $user->children()->createMany($clean);
                }
            }

            if ($request->filled('email')) {
                $user->markEmailAsVerified();
            }

            DB::commit();

            return response([
                'success' => true,
                'message' => 'បង្កើតព័ត៌មានមន្ត្រីដោយជោគជ័យ',
                'user' => new UserResource($user->load(['department', 'office', 'position', 'additionalPositions', 'outOfFrameworkStatuses', 'unpaidLeaves', 'publicWorkHistories', 'privateWorkHistories', 'userDecorations', 'disciplinaryActions', 'educations', 'languages', 'siblings', 'children']))
            ], 201);

        } catch (Exception $e) {
            DB::rollBack();
            return response([
                'success' => false,
                'message' => 'មានបញ្ហាក្នុងការបង្កើតទិន្នន័យ: ' . $e->getMessage()
            ], 500);
        }
    }

    public function updateUser(UpdateUserRequest $request)
    {
        $user = User::where('id', $request->route('id'))->firstOrFail();
        $currentUser = $request->user();

        // ប្រសិនបើមិនមែនជា ADMIN មិនអាចកែប្រែទិន្នន័យ Admin បានឡើយ
        if (strtoupper($currentUser->level ?? '') !== 'ADMIN' && strtoupper($user->level ?? '') === 'ADMIN') {
            return response([
                'success' => false,
                'message' => 'មិនអាចកែប្រែទិន្នន័យរបស់អ្នកគ្រប់គ្រងប្រព័ន្ធ (Admin) បានឡើយ។'
            ], 403);
        }

        try {
            DB::beginTransaction();

            $data = $request->except(['password', 'profile_image', 'national_id_file', 'passport_file', '_method']);

            // មិនអនុញ្ញាតឱ្យ non-admin ដំឡើង level ជា ADMIN ឡើយ
            if (strtoupper($currentUser->level ?? '') !== 'ADMIN') {
                unset($data['level']);
            } elseif (isset($data['level'])) {
                $data['level'] = strtoupper($data['level']);
            }

            $effectiveLevel = strtoupper($data['level'] ?? $user->level ?? 'USER');
            if ($effectiveLevel === 'ADMIN') {
                $data['department_id'] = null;
                $data['office_id'] = null;
                $data['position_id'] = null;
                $data['employee_code'] = null;
                $data['mef_card_number'] = null;
                $data['permissions'] = null;
            }
            
            if ($request->filled('name_kh') || $request->filled('name_en')) {
                $data['name'] = $request->name_kh ?? $request->name_en;
            }

            if ($effectiveLevel !== 'ADMIN' && $request->has('permissions')) {
                $perms = is_array($request->permissions) ? $request->permissions : json_decode($request->permissions, true);
                $data['permissions'] = is_array($perms) ? $perms : null;
            }

            if ($request->filled('password')) {
                $data['password'] = Hash::make($request->password);
                $user->tokens()->delete();
            }

            // ✅ Handle Profile Image Update ចូល Storage Disk
            if ($request->hasFile('profile_image')) {
                // លុបរូបចាស់បើមាន
                if ($user->profile_image) {
                    Storage::disk('public')->delete($user->profile_image);
                    $oldThumb = str_replace('users/profile-images/', 'users/profile-images/thumbnails/', $user->profile_image);
                    StorageService::delete($oldThumb);
                }

                $file = $request->file('profile_image');
                $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();

                // រក្សាទុកក្នុង users/profile-images
                StorageService::storeAs($file, 'users/profile-images', $filename);

                // រក្សាទុកចម្លងទៅ thumbnails ផងដែរ
                StorageService::storeAs($file, 'users/profile-images/thumbnails', $filename);

                $data['profile_image'] = 'users/profile-images/' . $filename;
            }

            // ✅ Handle National ID File Update
            if ($request->hasFile('national_id_file')) {
                if ($user->getRawOriginal('national_id_file')) {
                    StorageService::delete($user->getRawOriginal('national_id_file'));
                }
                $file = $request->file('national_id_file');
                $filename = time() . '_nid_' . uniqid() . '.' . $file->getClientOriginalExtension();
                StorageService::storeAs($file, 'users/national-ids', $filename);
                $data['national_id_file'] = 'users/national-ids/' . $filename;
            }

            // ✅ Handle Passport File Update
            if ($request->hasFile('passport_file')) {
                if ($user->getRawOriginal('passport_file')) {
                    StorageService::delete($user->getRawOriginal('passport_file'));
                }
                $file = $request->file('passport_file');
                $filename = time() . '_passport_' . uniqid() . '.' . $file->getClientOriginalExtension();
                StorageService::storeAs($file, 'users/passports', $filename);
                $data['passport_file'] = 'users/passports/' . $filename;
            }

            $dateFields = [
                'dob', 'national_id_expired_date', 'passport_expired_date', 
                'first_service_date', 'first_appointment_date', 'current_appointment_date', 'current_position_date',
                'officer_status_date',
                'father_dob', 'mother_dob', 'spouse_dob'
            ];
            foreach ($dateFields as $f) {
                if (isset($data[$f]) && $data[$f] === '') {
                    $data[$f] = null;
                }
            }

            $user->update($data);

            if ($user->employee_type === 'CIVIL_SERVICE') {
                if ($request->has('additional_positions')) {
                    $additionalPositions = json_decode($request->additional_positions, true);
                    if (is_array($additionalPositions)) {
                        $user->additionalPositions()->delete();
                        $clean = array_map(function ($item) {
                            unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                            foreach (['date', 'start_date', 'end_date'] as $f) {
                                if (isset($item[$f]) && $item[$f] === '') { $item[$f] = null; }
                            }
                            return $item;
                        }, $additionalPositions);
                        $user->additionalPositions()->createMany($clean);
                    }
                }

                if ($request->has('out_of_framework_statuses')) {
                    $outOfFramework = json_decode($request->out_of_framework_statuses, true);
                    if (is_array($outOfFramework)) {
                        $user->outOfFrameworkStatuses()->delete();
                        $clean = array_map(function ($item) {
                            unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                            foreach (['date', 'start_date', 'end_date'] as $f) {
                                if (isset($item[$f]) && $item[$f] === '') { $item[$f] = null; }
                            }
                            return $item;
                        }, $outOfFramework);
                        $user->outOfFrameworkStatuses()->createMany($clean);
                    }
                }

                if ($request->has('unpaid_leaves')) {
                    $unpaidLeaves = json_decode($request->unpaid_leaves, true);
                    if (is_array($unpaidLeaves)) {
                        $user->unpaidLeaves()->delete();
                        $clean = array_map(function ($item) {
                            unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                            foreach (['date', 'start_date', 'end_date'] as $f) {
                                if (isset($item[$f]) && $item[$f] === '') { $item[$f] = null; }
                            }
                            return $item;
                        }, $unpaidLeaves);
                        $user->unpaidLeaves()->createMany($clean);
                    }
                }
            } else {
                $user->additionalPositions()->delete();
                $user->outOfFrameworkStatuses()->delete();
                $user->unpaidLeaves()->delete();
            }

            if ($request->has('public_work_histories')) {
                $publicWork = json_decode($request->public_work_histories, true);
                if (is_array($publicWork)) {
                    $user->publicWorkHistories()->delete();
                    $clean = array_map(function ($item) {
                        unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                        foreach (['date', 'start_date', 'end_date'] as $f) {
                            if (isset($item[$f]) && $item[$f] === '') { $item[$f] = null; }
                        }
                        return $item;
                    }, $publicWork);
                    $user->publicWorkHistories()->createMany($clean);
                }
            }

            if ($request->has('private_work_histories')) {
                $privateWork = json_decode($request->private_work_histories, true);
                if (is_array($privateWork)) {
                    $user->privateWorkHistories()->delete();
                    $clean = array_map(function ($item) {
                        unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                        foreach (['date', 'start_date', 'end_date'] as $f) {
                            if (isset($item[$f]) && $item[$f] === '') { $item[$f] = null; }
                        }
                        return $item;
                    }, $privateWork);
                    $user->privateWorkHistories()->createMany($clean);
                }
            }

            if ($request->has('user_decorations')) {
                $decorations = json_decode($request->user_decorations, true);
                if (is_array($decorations)) {
                    $user->userDecorations()->delete();
                    $clean = array_map(function ($item) {
                        unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                        foreach (['date', 'start_date', 'end_date'] as $f) {
                            if (isset($item[$f]) && $item[$f] === '') { $item[$f] = null; }
                        }
                        return $item;
                    }, $decorations);
                    $user->userDecorations()->createMany($clean);
                }
            }

            if ($request->has('disciplinary_actions')) {
                $disciplines = json_decode($request->disciplinary_actions, true);
                if (is_array($disciplines)) {
                    $user->disciplinaryActions()->delete();
                    $clean = array_map(function ($item) {
                        unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                        foreach (['date', 'start_date', 'end_date'] as $f) {
                            if (isset($item[$f]) && $item[$f] === '') { $item[$f] = null; }
                        }
                        return $item;
                    }, $disciplines);
                    $user->disciplinaryActions()->createMany($clean);
                }
            }

            if ($request->has('user_educations')) {
                $educations = json_decode($request->user_educations, true);
                if (is_array($educations)) {
                    $user->educations()->delete();
                    $clean = [];
                    foreach ($educations as $idx => $item) {
                        unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                        foreach (['date', 'start_date', 'end_date'] as $f) {
                            if (isset($item[$f]) && $item[$f] === '') { $item[$f] = null; }
                        }
                        if ($request->hasFile("education_file_{$idx}")) {
                            $file = $request->file("education_file_{$idx}");
                            $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                            StorageService::storeAs($file, 'users/educations', $filename);
                            $item['certificate_file'] = 'users/educations/' . $filename;
                        }
                        $clean[] = $item;
                    }
                    $user->educations()->createMany($clean);
                }
            }

            if ($request->has('user_languages')) {
                $languages = json_decode($request->user_languages, true);
                if (is_array($languages)) {
                    $user->languages()->delete();
                    $clean = array_map(function ($item) {
                        unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                        return $item;
                    }, $languages);
                    $user->languages()->createMany($clean);
                }
            }

            if ($request->has('user_siblings')) {
                $siblings = json_decode($request->user_siblings, true);
                if (is_array($siblings)) {
                    $user->siblings()->delete();
                    $clean = array_map(function ($item) {
                        unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                        if (isset($item['dob']) && $item['dob'] === '') { $item['dob'] = null; }
                        return $item;
                    }, $siblings);
                    $user->siblings()->createMany($clean);
                }
            }

            if ($request->has('user_children')) {
                $children = json_decode($request->user_children, true);
                if (is_array($children)) {
                    $user->children()->delete();
                    $clean = array_map(function ($item) {
                        unset($item['id'], $item['user_id'], $item['created_at'], $item['updated_at']);
                        if (isset($item['dob']) && $item['dob'] === '') { $item['dob'] = null; }
                        return $item;
                    }, $children);
                    $user->children()->createMany($clean);
                }
            }

            DB::commit();

        } catch (Exception $e) {
            DB::rollBack();
            return response([
                'success' => false,
                'message' => 'មានបញ្ហាក្នុងការកែប្រែទិន្នន័យ: ' . $e->getMessage()
            ], 500);
        }

        return response([
            'success' => true,
            'message' => 'ទិន្នន័យត្រូវបានកែប្រែដោយជោគជ័យ។',
            'user' => new UserResource($user->load(['department', 'office', 'position', 'additionalPositions', 'outOfFrameworkStatuses', 'unpaidLeaves', 'publicWorkHistories', 'privateWorkHistories', 'userDecorations', 'disciplinaryActions', 'educations', 'languages', 'siblings', 'children'])),
        ], 200);
    }

    public function deleteUser(DeleteUserRequest $request)
    {
        $user = User::where('id', $request->route('id'))->firstOrFail();

        // ផ្លាស់ប្តូរការលុបទៅជាការផ្អាកដំណើរការ (Deactivation) ដើម្បីរក្សាប្រវត្តិឯកសារ និងសុចរិតភាព Foreign Keys
        $user->update(['status' => 'INACTIVE']);
        $user->tokens()->delete();

        return response([
            'success' => true,
            'message' => 'គណនីអ្នកប្រើប្រាស់ត្រូវបានផ្អាកដំណើរការ (Deactivated) ដោយជោគជ័យ ដើម្បីរក្សាប្រវត្តិឯកសារ។'
        ], 200);
    }

    public function toggleUserStatus(ToggleUserStatusRequest $request)
    {
        $user = User::where('id', $request->route('id'))->firstOrFail();

        // មិនអនុញ្ញាតឱ្យ non-admin បិទគណនី ADMIN ឡើយ
        if (strtoupper($request->user()->level ?? '') !== 'ADMIN' && strtoupper($user->level ?? '') === 'ADMIN') {
            return response([
                'success' => false,
                'message' => 'មិនអាចផ្លាស់ប្តូរស្ថានភាពរបស់អ្នកគ្រប់គ្រងប្រព័ន្ធ (Admin) បានឡើយ។'
            ], 403);
        }

        try {
            DB::beginTransaction();
            $user->status = $user->status === 'ENABLED' ? 'DISABLED' : 'ENABLED';

            if ($user->status === 'DISABLED') {
                $user->tokens()->delete();
            }

            $user->save();
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            return response([
                'success' => false,
                'message' => 'មានបញ្ហាក្នុងការប្តូរស្ថានភាព'
            ], 500);
        }

        return response([
            'success' => true,
            'message' => 'ស្ថានភាពត្រូវបានប្តូរ។',
            'user' => new UserResource($user->load(['department', 'office', 'position']))
        ], 200);
    }
   
public function getProfile(Request $request)
{
    // Load ទំនាក់ទំនងជាមួយ Table ផ្សេងៗ (ឧ. department, position, ឫ info ផ្សេងទៀត)
    $user = $request->user()->load(['department', 'position']);

    return response()->json([
        'success' => true,
        'data' => $user
    ]);
}

    /**
     * កំណត់សិទ្ធិប្រើប្រាស់ម៉ឺនុយ (LeftSidebar Permissions)
     */
    public function updateUserPermissions(Request $request, $id)
    {
        $request->validate([
            'permissions' => 'nullable|array',
            'permissions.*' => 'string',
            'reset_default' => 'nullable|boolean',
        ]);

        $user = User::findOrFail($id);
        $currentUser = $request->user();

        // ត្រូវតែជា ADMIN ឬមានសិទ្ធិ users
        if (strtoupper($currentUser->level ?? '') !== 'ADMIN' && !$currentUser->hasPermission('users')) {
            return response([
                'success' => false,
                'message' => 'គ្មានសិទ្ធិកំណត់សិទ្ធិប្រើប្រាស់ឡើយ។'
            ], 403);
        }

        // ប្រសិនបើមិនមែនជា ADMIN មិនអាចកែប្រែសិទ្ធិរបស់ ADMIN បានឡើយ
        if (strtoupper($currentUser->level ?? '') !== 'ADMIN' && strtoupper($user->level ?? '') === 'ADMIN') {
            return response([
                'success' => false,
                'message' => 'មិនអាចកែប្រែសិទ្ធិរបស់អ្នកគ្រប់គ្រងប្រព័ន្ធ (Admin) បានឡើយ។'
            ], 403);
        }

        if ($request->boolean('reset_default')) {
            $user->permissions = null;
        } else {
            $perms = $request->input('permissions', []);
            $user->permissions = is_array($perms) ? array_values(array_unique($perms)) : [];
        }
        $user->save();

        return response([
            'success' => true,
            'message' => 'បានកំណត់សិទ្ធិប្រើប្រាស់ដោយជោគជ័យ',
            'user' => new UserResource($user->load(['department', 'office', 'position']))
        ], 200);
    }

    /**
     * Batch import users from Excel
     */
    public function importUsers(Request $request)
    {
        $request->validate([
            'users' => 'required|array|min:1',
            'users.*.name_kh' => 'required|string|max:255',
            'users.*.email' => 'required|email|max:255',
        ]);

        $rows = $request->input('users');

        $departments = Department::all();
        $offices = Office::all();
        $positions = Position::all();

        $existingIds = User::pluck('id')->toArray();
        $existingEmails = User::pluck('email')->map(fn($e) => strtolower(trim($e)))->toArray();
        $existingEmployeeCodes = User::whereNotNull('employee_code')
            ->pluck('employee_code')
            ->map(fn($c) => strtolower(trim($c)))
            ->toArray();

        $imported = [];
        $errors = [];
        $seenBatchIds = [];
        $seenBatchEmails = [];
        $seenBatchCodes = [];

        $parseDate = function ($d) {
            if (empty($d)) return null;
            $trimmed = trim((string)$d);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) return $trimmed;
            $ts = strtotime($trimmed);
            return $ts ? date('Y-m-d', $ts) : null;
        };

        $defaultPasswordHash = Hash::make('123456');

        DB::beginTransaction();
        try {
            foreach ($rows as $index => $row) {
                $rowNum = $index + 2;
                $nameKh = trim($row['name_kh'] ?? '');
                $nameEn = trim($row['name_en'] ?? '');
                $email = strtolower(trim($row['email'] ?? ''));
                $empCode = trim($row['employee_code'] ?? '');
                $rawId = trim((string)($row['id'] ?? ''));

                $customId = null;
                $isAdminUpdate = false;
                if (!empty($rawId)) {
                    if (!ctype_digit($rawId) || (int)$rawId < 1) {
                        $errors[] = "ជួរទី {$rowNum} ({$nameKh}): ID '{$rawId}' ត្រូវតែជាលេខវិជ្ជមាន";
                        continue;
                    }
                    $parsedId = (int)$rawId;
                    if ($parsedId === 1 && User::where('id', 1)->exists()) {
                        // Allow updating existing Admin ID 1
                        $customId = 1;
                        $isAdminUpdate = true;
                        $seenBatchIds[] = 1;
                    } elseif (in_array($parsedId, $existingIds) || in_array($parsedId, $seenBatchIds)) {
                        $errors[] = "ជួរទី {$rowNum} ({$nameKh}): ID '{$parsedId}' មានក្នុងប្រព័ន្ធរួចហើយ";
                        continue;
                    } else {
                        $customId = $parsedId;
                        $seenBatchIds[] = $parsedId;
                    }
                }

                if (empty($nameKh)) {
                    $errors[] = "ជួរទី {$rowNum}: គ្មានគោត្តនាម និងនាម (ខ្មែរ)";
                    continue;
                }

                if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = "ជួរទី {$rowNum} ({$nameKh}): អ៊ីមែល '{$email}' មិនត្រឹមត្រូវ";
                    continue;
                }

                if (in_array($email, $existingEmails) || in_array($email, $seenBatchEmails)) {
                    if ($isAdminUpdate && User::where('id', 1)->where('email', $email)->exists()) {
                        // Allowed: row 1 email matches admin user
                    } else {
                        $errors[] = "ជួរទី {$rowNum} ({$nameKh}): អ៊ីមែល '{$email}' មានក្នុងប្រព័ន្ធរួចហើយ";
                        continue;
                    }
                }
                $seenBatchEmails[] = $email;

                if (!empty($empCode)) {
                    $empCodeLower = strtolower($empCode);
                    if (in_array($empCodeLower, $existingEmployeeCodes) || in_array($empCodeLower, $seenBatchCodes)) {
                        if ($isAdminUpdate && User::where('id', 1)->whereRaw('LOWER(employee_code) = ?', [$empCodeLower])->exists()) {
                            // Allowed: row 1 employee_code matches admin user
                        } else {
                            $errors[] = "ជួរទី {$rowNum} ({$nameKh}): អត្តលេខ '{$empCode}' មានក្នុងប្រព័ន្ធរួចហើយ";
                            continue;
                        }
                    }
                    $seenBatchCodes[] = $empCodeLower;
                }

                // Match Department
                $departmentId = null;
                $deptVal = trim($row['department'] ?? $row['department_name'] ?? $row['department_id'] ?? '');
                if (!empty($deptVal)) {
                    $d = $departments->first(function ($dept) use ($deptVal) {
                        return strcasecmp($dept->code, $deptVal) === 0
                            || mb_stripos($dept->name_kh, $deptVal) !== false
                            || (string)$dept->id === (string)$deptVal;
                    });
                    if ($d) $departmentId = $d->id;
                }

                // Match Office
                $officeId = null;
                $offVal = trim($row['office'] ?? $row['office_name'] ?? $row['office_id'] ?? '');
                if (!empty($offVal)) {
                    $o = $offices->first(function ($off) use ($offVal, $departmentId) {
                        $matchName = strcasecmp($off->code, $offVal) === 0
                            || mb_stripos($off->name_kh, $offVal) !== false
                            || (string)$off->id === (string)$offVal;
                        if ($departmentId) {
                            return $matchName && $off->department_id == $departmentId;
                        }
                        return $matchName;
                    });
                    if (!$o) {
                        $o = $offices->first(function ($off) use ($offVal) {
                            return strcasecmp($off->code, $offVal) === 0
                                || mb_stripos($off->name_kh, $offVal) !== false
                                || (string)$off->id === (string)$offVal;
                        });
                    }
                    if ($o) {
                        $officeId = $o->id;
                        if (!$departmentId && $o->department_id) {
                            $departmentId = $o->department_id;
                        }
                    }
                }

                // Match Position
                $positionId = null;
                $posVal = trim($row['position'] ?? $row['position_name'] ?? $row['position_id'] ?? '');
                if (!empty($posVal)) {
                    $p = $positions->first(function ($pos) use ($posVal) {
                        return mb_stripos($pos->title_kh, $posVal) !== false
                            || (string)$pos->id === (string)$posVal;
                    });
                    if ($p) $positionId = $p->id;
                }

                // Gender: enum('Male', 'Female')
                $rawGender = trim($row['gender'] ?? 'ប្រុស');
                $gender = 'Male';
                if (mb_stripos($rawGender, 'ស្រី') !== false || strtoupper($rawGender) === 'FEMALE' || strtoupper($rawGender) === 'F') {
                    $gender = 'Female';
                }

                // Employee Type: enum('CIVIL_SERVICE','STATUTORY','CONTRACT','OTHER')
                $rawEmpType = trim($row['employee_type'] ?? 'CIVIL_SERVICE');
                $empType = 'CIVIL_SERVICE';
                if (mb_stripos($rawEmpType, 'កិច្ចសន្យា') !== false || strtoupper($rawEmpType) === 'CONTRACT') {
                    $empType = 'CONTRACT';
                } elseif (mb_stripos($rawEmpType, 'កម្មសិក្សា') !== false || strtoupper($rawEmpType) === 'STATUTORY') {
                    $empType = 'STATUTORY';
                } elseif (mb_stripos($rawEmpType, 'ផ្សេង') !== false || strtoupper($rawEmpType) === 'OTHER') {
                    $empType = 'OTHER';
                }

                // Officer Status
                $rawStatus = trim($row['officer_status'] ?? 'ACTIVE');
                $officerStatus = 'ACTIVE';
                if (mb_stripos($rawStatus, 'លាឈប់') !== false || strtoupper($rawStatus) === 'RESIGNED') {
                    $officerStatus = 'RESIGNED';
                } elseif (mb_stripos($rawStatus, 'ចូលនិវត្តន៍') !== false || strtoupper($rawStatus) === 'RETIRED') {
                    $officerStatus = 'RETIRED';
                } elseif (mb_stripos($rawStatus, 'ផ្លាស់ប្តូរ') !== false || strtoupper($rawStatus) === 'TRANSFERRED') {
                    $officerStatus = 'TRANSFERRED';
                } elseif (mb_stripos($rawStatus, 'ព្យួរ') !== false || strtoupper($rawStatus) === 'SUSPENDED') {
                    $officerStatus = 'SUSPENDED';
                }

                $rawPass = trim((string)($row['password'] ?? ''));
                $password = (empty($rawPass) || $rawPass === '123456') ? $defaultPasswordHash : Hash::make($rawPass);

                $userData = [
                    'name' => !empty($nameKh) ? $nameKh : ($nameEn ?: 'System User'),
                    'name_kh' => $nameKh,
                    'name_en' => $nameEn ?: null,
                    'email' => $email,
                    'password' => $password,
                    'gender' => $gender,
                    'phone' => trim($row['phone'] ?? '') ?: null,
                    'dob' => $parseDate($row['dob'] ?? null),
                    'employee_code' => !empty($empCode) ? $empCode : null,
                    'mef_card_number' => trim($row['mef_card_number'] ?? '') ?: null,
                    'national_id_number' => trim($row['national_id_number'] ?? '') ?: null,
                    'birth_place' => trim($row['birth_place'] ?? '') ?: null,
                    'current_address' => trim($row['current_address'] ?? '') ?: null,
                    'first_service_date' => $parseDate($row['first_service_date'] ?? null),
                    'department_id' => $departmentId,
                    'office_id' => $officeId,
                    'position_id' => $positionId,
                    'employee_type' => $empType,
                    'officer_status' => $officerStatus,
                    'level' => 'USER',
                    'status' => 'ENABLED',
                ];

                if ($isAdminUpdate) {
                    $existingFirst = User::find(1);
                    if ($existingFirst && !$existingFirst->isAdminAccount()) {
                        $existingFirst->forceFill($userData);
                        $existingFirst->save();
                        $imported[] = [
                            'id' => 1,
                            'name_kh' => $existingFirst->name_kh,
                            'email' => $existingFirst->email,
                        ];
                        continue;
                    }
                }

                $user = new User();
                $user->forceFill($userData);
                if ($customId !== null) {
                    $user->id = $customId;
                }
                $user->save();

                $imported[] = [
                    'id' => $user->id,
                    'name_kh' => $user->name_kh,
                    'email' => $user->email,
                ];
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'នាំចូលទិន្នន័យមន្ត្រីបានជោគជ័យ',
                'imported_count' => count($imported),
                'failed_count' => count($errors),
                'errors' => $errors,
                'imported' => $imported,
            ], 200);

        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'មានបញ្ហាក្នុងការនាំចូលទិន្នន័យ៖ ' . $e->getMessage(),
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}