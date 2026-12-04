<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use App\Services\FileUrlService;
use App\Services\ImageClassService;
use App\Services\StorageService;
use Carbon\Carbon;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasApiTokens;

    /**
     * ឈុតសិទ្ធិម៉ឺនុយសម្រាប់គណនី ADMIN (គ្រប់គ្រងប្រព័ន្ធសុទ្ធសាធ - មិនអាចប្រើមុខងារប្រតិបត្តិការរបស់មន្ត្រីឡើយ)
     */
    public const ADMIN_SYSTEM_PERMISSIONS = [
        'dashboard',
        'users',
        'attendances',
        'manage-document-templates',
        'manage-meeting-rooms',
        'departments',
        'divisions',
        'positions',
        'working-groups',
        'workflow-setup',
        'backups',
        'setting',
    ];

    /**
     * ឈុតសិទ្ធិម៉ឺនុយលំនាំដើមសម្រាប់គណនី USER ដែល Admin មិនទាន់បានកំណត់ផ្ទាល់ខ្លួន (permissions === null)
     */
    public const DEFAULT_OFFICER_PERMISSIONS = [
        'dashboard',
        'profile',
        'my-attendances',
        'leave-requests',
        'weekly-reports',
        'work-schedules',
        'inbound-documents',
        'outbound-documents',
        'document-templates',
        'meeting-rooms',
        'setting',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'id',
        'name',
        'name_kh',
        'name_en',
        'email',
        'telegram_chat_id',
        'telegram_username',
        'password',
        'profile_image',
        'signature_image',
        'level',
        'permissions',
        'saved_quick_phrases',
        'status',
        'department_id',
        'office_id',
        'position_id',
        'employee_code',
        'mef_card_number',
        'employee_type',
        'officer_status',
        'officer_status_date',
        'officer_status_reason',
        'gender',
        'marital_status',
        'dob',
        'birth_place',
        'current_address',
        'phone',
        'national_id_number',
        'national_id_expired_date',
        'national_id_file',
        'passport_number',
        'passport_expired_date',
        'passport_file',
        // ១. ព័ត៌មានបម្រើការងាររដ្ឋដំបូង (បន្ថែមថ្មី)
    'first_service_date',
    'first_appointment_date',
    'initial_framework',
    'initial_position',
    'initial_ministry',
    'initial_unit',
    'initial_department',
    'initial_office',

    // ២. ស្ថានភាពមុខងារបច្ចុប្បន្ន (បន្ថែមថ្មី)
    'current_framework',
    'current_appointment_date',
    'current_position_date',

    // ៧. ស្ថានភាពគ្រួសារ (ឪពុកម្តាយ និង សហព័ទ្ធ)
    'father_name', 'father_latin_name', 'father_status', 'father_dob', 'father_nationality', 'father_address', 'father_occupation', 'father_unit',
    'mother_name', 'mother_latin_name', 'mother_status', 'mother_dob', 'mother_nationality', 'mother_address', 'mother_occupation', 'mother_unit',
    'spouse_name', 'spouse_latin_name', 'spouse_status', 'spouse_dob', 'spouse_nationality', 'spouse_birthplace', 'spouse_occupation', 'spouse_unit', 'spouse_allowance', 'spouse_phone',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array
     */
    protected $appends = [
        'service_duration',
        'service_duration_formatted',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'dob' => 'date',
            'national_id_expired_date' => 'date',
            'passport_expired_date' => 'date',
            'first_service_date' => 'date',
            'first_appointment_date' => 'date',
            'current_appointment_date' => 'date',
            'current_position_date' => 'date',
            'officer_status_date' => 'date',
            'permissions' => 'array',
            'saved_quick_phrases' => 'array',
        ];
    }

    /**
     * ពិនិត្យថាតើជាគណនីអ្នកគ្រប់គ្រងប្រព័ន្ធ (ADMIN) ដែរឬទេ
     */
    public function isAdminAccount(): bool
    {
        return strtoupper($this->level ?? '') === 'ADMIN';
    }

    /**
     * Scope សម្រាប់ទាញយកតែគណនីមន្ត្រី (USER) ដោយមិនរាប់បញ្ចូលគណនី ADMIN
     */
    public function scopeOfficers(Builder $query): Builder
    {
        return $query->whereRaw("UPPER(COALESCE(users.level, 'USER')) != 'ADMIN'");
    }

    /**
     * Scope សម្រាប់ទាញយកតែគណនីអ្នកគ្រប់គ្រងប្រព័ន្ធ (ADMIN)
     */
    public function scopeAdmins(Builder $query): Builder
    {
        return $query->whereRaw("UPPER(COALESCE(users.level, 'USER')) = 'ADMIN'");
    }

    /**
     * ត្រួតពិនិត្យសិទ្ធិប្រើប្រាស់ម៉ឺនុយ ឬមុខងារនីមួយៗ
     * - ADMIN: មានសិទ្ធិតែលើម៉ឺនុយគ្រប់គ្រងប្រព័ន្ធ (ADMIN_SYSTEM_PERMISSIONS) ប៉ុណ្ណោះ
     * - USER ដែល permissions === null (មិនទាន់កំណត់ផ្ទាល់ខ្លួន): ប្រើ DEFAULT_OFFICER_PERMISSIONS
     * - USER ដែល Admin បានកំណត់ផ្ទាល់ខ្លួន (array រួមទាំង []): គោរពតាម array នោះ 100%
     */
    public function hasPermission(string $permission): bool
    {
        if ($this->isAdminAccount()) {
            return in_array($permission, self::ADMIN_SYSTEM_PERMISSIONS, true);
        }

        $perms = $this->permissions;
        if (is_string($perms)) {
            $decoded = json_decode($perms, true);
            $perms = is_array($decoded) ? $decoded : null;
        }

        // ប្រសិនបើ Admin មិនទាន់ធ្លាប់កំណត់សិទ្ធិផ្ទាល់ខ្លួន (null) -> ប្រើលំនាំដើមរបស់មន្ត្រីទូទៅ
        if ($perms === null) {
            return in_array($permission, self::DEFAULT_OFFICER_PERMISSIONS, true);
        }

        // ប្រសិនបើ Admin បានកំណត់ផ្ទាល់ខ្លួនរួចហើយ (រួមទាំង [] = បិទទាំងអស់) -> គោរពតាមការកំណត់ 100%
        if (!is_array($perms)) {
            return false;
        }

        return in_array($permission, $perms, true);
    }

    /**
     * ពិនិត្យថាតើមន្ត្រីមានសិទ្ធិគ្រប់គ្រង/អនុម័តបន្ទប់ប្រជុំដែរឬទេ
     */
    public function canManageRooms(?int $roomId = null): bool
    {
        if (strtoupper($this->level ?? '') === 'ADMIN') {
            return true;
        }

        if ($this->hasPermission('manage-meeting-rooms')) {
            return true;
        }

        if ($roomId !== null) {
            return MeetingRoom::where('id', $roomId)->where('manager_id', $this->id)->exists();
        }

        return MeetingRoom::where('manager_id', $this->id)->exists();
    }

    /**
     * ទំនាក់ទំនងទៅកាន់តារាង Department (នាយកដ្ឋាន)
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    /**
     * ទំនាក់ទំនងទៅកាន់តារាង Office (ការិយាល័យ)
     */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'office_id');
    }

    /**
     * ទំនាក់ទំនងទៅកាន់តារាង Position (តួនាទី)
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'position_id');
    }

    /**
     * Send Password Reset Notification
     */
    public function sendPasswordResetNotification($token, $callback_url = null)
    {
        $this->notify(new ResetPasswordNotification($token, $callback_url));
    }

    /**
     * ពិនិត្យមើលថាតើ Password ទំនេរឬអត់
     */
    protected function passwordNull(): Attribute
    {
        return Attribute::make(
            get: fn() => empty($this->password),
        );
    }

    /**
     * ទាញយក Full URL នៃ Profile Image (Served securely via temporary signed route)
     */
    protected function profileImage(): Attribute
    {
        return Attribute::make(
            get: function () {
                $imagePath = $this->getRawOriginal('profile_image');
                if (empty($imagePath)) {
                    return null;
                }

                $viewer = auth()->user() ?? request()?->user();
                if (!$viewer) {
                    return null;
                }

                return FileUrlService::signed($imagePath, 30);
            },
        );
    }

    /**
     * ទាញយក Full URL នៃ Signature Image (Served securely via temporary signed route)
     */
    protected function signatureImage(): Attribute
    {
        return Attribute::make(
            get: function () {
                $imagePath = $this->getRawOriginal('signature_image');
                if (empty($imagePath)) {
                    return null;
                }

                $viewer = auth()->user() ?? request()?->user();
                if (!$viewer) {
                    return null;
                }

                // Allowed if self
                if ((int)$viewer->id === (int)$this->id) {
                    return FileUrlService::signed($imagePath, 30);
                }

                // Allowed if viewer can access at least one response where $this->id is drafter or approver
                $targetId = (int)$this->id;
                $hasAccess = InboundDocumentResponse::query()
                    ->accessibleByViewer($viewer)
                    ->where(function ($q) use ($targetId) {
                        $q->where('drafted_by', $targetId)
                          ->orWhereHas('approvals', fn($aq) => $aq->where('user_id', $targetId));
                    })
                    ->exists();

                return $hasAccess ? FileUrlService::signed($imagePath, 30) : null;
            },
        );
    }

    /**
     * ទាញយក Full URL នៃ Profile Thumbnail (Served securely via temporary signed route)
     */
    protected function profileThumbnail(): Attribute
    {
        return Attribute::make(
            get: function () {
                $imagePath = $this->getRawOriginal('profile_image');
                if (empty($imagePath)) {
                    return null;
                }

                $viewer = auth()->user() ?? request()?->user();
                if (!$viewer) {
                    return null;
                }

                try {
                    $thumbnailPath = ImageClassService::forUserModel()->thumbnailPath($imagePath);
                    if ($thumbnailPath && StorageService::exists($thumbnailPath)) {
                        return FileUrlService::signed($thumbnailPath, 30);
                    }
                } catch (\Throwable $e) {
                    // Fallback
                }

                return FileUrlService::signed($imagePath, 30);
            },
        );
    }

    /**
     * Get Full URL for National ID file (Self or Admin only, 5 min)
     */
    protected function nationalIdFile(): Attribute
    {
        return Attribute::make(
            get: function () {
                $file = $this->getRawOriginal('national_id_file');
                if (empty($file)) {
                    return null;
                }

                $viewer = auth()->user() ?? request()?->user();
                if (!$viewer) {
                    return null;
                }

                $isAdmin = (strtoupper($viewer->level ?? '') === 'ADMIN');
                if ((int)$viewer->id !== (int)$this->id && !$isAdmin) {
                    return null;
                }

                return FileUrlService::signed($file, 5);
            }
        );
    }

    /**
     * Get Full URL for Passport file (Self or Admin only, 5 min)
     */
    protected function passportFile(): Attribute
    {
        return Attribute::make(
            get: function () {
                $file = $this->getRawOriginal('passport_file');
                if (empty($file)) {
                    return null;
                }

                $viewer = auth()->user() ?? request()?->user();
                if (!$viewer) {
                    return null;
                }

                $isAdmin = (strtoupper($viewer->level ?? '') === 'ADMIN');
                if ((int)$viewer->id !== (int)$this->id && !$isAdmin) {
                    return null;
                }

                return FileUrlService::signed($file, 5);
            }
        );
    }

    // --- Query Scopes ---

    protected function scopeIsAdmin(Builder $query): void
    {
        $query->where('level', 'ADMIN');
    }

    protected function scopeIsUser(Builder $query): void
    {
        $query->where('level', 'USER');
    }

    protected function scopeIsEnabled(Builder $query): void
    {
        $query->where('status', 'ENABLED');
    }

    protected function scopeIsDisabled(Builder $query): void
    {
        $query->where('status', 'DISABLED');
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class, 'user_id');
    }

    public function additionalPositions()
    {
        return $this->hasMany(AdditionalPosition::class, 'user_id');
    }

    public function outOfFrameworkStatuses()
    {
        return $this->hasMany(OutOfFrameworkStatus::class, 'user_id');
    }

    public function unpaidLeaves()
    {
        return $this->hasMany(UnpaidLeave::class, 'user_id');
    }

    public function publicWorkHistories()
    {
        return $this->hasMany(PublicWorkHistory::class, 'user_id');
    }

    public function privateWorkHistories()
    {
        return $this->hasMany(PrivateWorkHistory::class, 'user_id');
    }

    public function userDecorations()
    {
        return $this->hasMany(UserDecoration::class, 'user_id');
    }

    public function disciplinaryActions()
    {
        return $this->hasMany(DisciplinaryAction::class, 'user_id');
    }

    public function educations()
    {
        return $this->hasMany(UserEducation::class, 'user_id');
    }

    public function languages()
    {
        return $this->hasMany(UserLanguage::class, 'user_id');
    }

    public function siblings()
    {
        return $this->hasMany(UserSibling::class, 'user_id');
    }

    public function children()
    {
        return $this->hasMany(UserChild::class, 'user_id');
    }

    /**
     * គណនារយៈពេលនៃការធ្វើការងាររបស់មន្ត្រី (អតីតភាពការងារ)
     */
    public function getServiceDurationAttribute(): ?array
    {
        $startDate = $this->first_service_date ?? $this->first_appointment_date;
        if (!$startDate) {
            return null;
        }

        try {
            $start = Carbon::parse($startDate);
            if (in_array($this->officer_status, ['RESIGNED', 'RETIRED', 'TRANSFERRED', 'SUSPENDED']) && $this->officer_status_date) {
                $end = Carbon::parse($this->officer_status_date);
            } else {
                $end = Carbon::now();
            }

            if ($end->lessThan($start)) {
                return ['years' => 0, 'months' => 0, 'days' => 0];
            }

            $diff = $start->diff($end);
            return [
                'years' => $diff->y,
                'months' => $diff->m,
                'days' => $diff->d,
                'total_days' => (int) $start->diffInDays($end),
            ];
        } catch (\Exception $e) {
            return null;
        }
    }

    public function getServiceDurationFormattedAttribute(): ?string
    {
        $duration = $this->service_duration;
        if (!$duration) {
            return null;
        }

        $years = $duration['years'];
        $months = $duration['months'];
        $days = $duration['days'];

        $parts = [];
        if ($years > 0) {
            $parts[] = "{$years} ឆ្នាំ";
        }
        if ($months > 0) {
            $parts[] = "{$months} ខែ";
        }
        if ($years === 0 && $months === 0) {
            $parts[] = $days > 0 ? "{$days} ថ្ងៃ" : "ទើបចូលបម្រើការងារ";
        }

        return implode(' ', $parts);
    }

    /**
     * ទំនាក់ទំនងទៅកាន់តារាង WorkSchedule (កាលវិភាគការងាររបស់មន្ត្រី)
     */
    public function workSchedules(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WorkSchedule::class, 'user_id');
    }

    /**
     * ទំនាក់ទំនងទៅកាន់តារាង RoomBooking (ការកក់បន្ទប់ប្រជុំរបស់មន្ត្រី)
     */
    public function roomBookings(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(RoomBooking::class, 'user_id');
    }

    /**
     * ទំនាក់ទំនងទៅកាន់បន្ទប់ប្រជុំដែលមន្ត្រីទទួលខុសត្រូវផ្ទាល់ (Room Manager)
     */
    public function managedRooms(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MeetingRoom::class, 'manager_id');
    }

    /**
     * ទំនាក់ទំនងទៅកាន់ពាក្យសុំច្បាប់របស់មន្ត្រី
     */
    public function leaveRequests(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(LeaveRequest::class, 'user_id');
    }

    /**
     * សំណើសុំច្បាប់ដែលកំពុងរង់ចាំការពិនិត្យរបស់មន្ត្រី/ថ្នាក់ដឹកនាំរូបនេះ
     */
    public function pendingLeaveReviews(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(LeaveRequest::class, 'current_approver_id')->where('status', 'PENDING');
    }

    /**
     * សមាជិកភាពក្នុងក្រុមការងារនានា (Working Group Memberships)
     */
    public function workingGroupMemberships(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WorkingGroupMember::class, 'user_id');
    }

    /**
     * ក្រុមការងារដែលមន្ត្រីរូបនេះជាសមាជិក (Working Groups)
     */
    public function workingGroups(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(WorkingGroup::class, 'working_group_members')
            ->withPivot(['id', 'role', 'custom_role_kh', 'order_index', 'status', 'joined_date'])
            ->withTimestamps();
    }

    /**
     * ការកំណត់លំហូរឯកសារ (Workflow Config: View Group & Sending Group)
     */
    public function workflowConfig(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(DocumentWorkflowConfig::class, 'user_id');
    }
}