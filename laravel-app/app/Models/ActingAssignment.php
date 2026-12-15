<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * ការធ្វើការជំនួស (Acting / Handover): acting_user ធ្វើការជំនួស principal_user ក្នុងរយៈពេលកំណត់
 */
class ActingAssignment extends Model
{
    protected $fillable = [
        'acting_user_id',
        'principal_user_id',
        'starts_at',
        'ends_at',
        'note',
        'created_by',
        'revoked_at',
        'revoked_by',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    protected $appends = ['is_active'];

    public function actingUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acting_user_id');
    }

    public function principalUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'principal_user_id');
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Acting assignments in force at the given moment (not revoked, started, not yet ended).
     */
    public function scopeActive(Builder $query, ?Carbon $at = null): Builder
    {
        $at = $at ?: Carbon::now();

        return $query->whereNull('revoked_at')
            ->where('starts_at', '<=', $at)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $at));
    }

    public function getIsActiveAttribute(): bool
    {
        $now = Carbon::now();

        return $this->revoked_at === null
            && $this->starts_at && $this->starts_at->lte($now)
            && ($this->ends_at === null || $this->ends_at->gte($now));
    }
}
