<?php

namespace App\Services;

use App\Models\ActingAssignment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * ការធ្វើការជំនួស (Acting / Handover)
 *
 * - User A ធ្វើការជំនួស User B (ActingAssignment active) => A អាចធ្វើការក្នុងនាម B
 * - ខ្សែសង្វាក់ (Chain): C ជំនួស A ហើយ A ជំនួស B => C ក៏អាចធ្វើការក្នុងនាម B ផងដែរ
 * - ពេលធ្វើការជំនួស request ត្រូវបានដំណើរការក្នុងនាម principal (rank, Workflow Setup, assignments)
 *   ហើយអ្នកចុចពិតប្រាកដត្រូវបានរក្សាទុកក្នុង request attribute `acting_real_user`
 */
class ActingService
{
    public const MAX_CHAIN_DEPTH = 5;

    public const REQUEST_ATTRIBUTE = 'acting_real_user';

    /**
     * Users that $actor may currently act for (direct and chained), excluding $actor.
     *
     * @return Collection<int, User>
     */
    public static function principalsFor(User $actor): Collection
    {
        $ids = self::walk([(int) $actor->id], 'acting_user_id', 'principal_user_id');
        unset($ids[(int) $actor->id]);

        if (empty($ids)) {
            return collect();
        }

        return User::officers()
            ->with(['position', 'department', 'office'])
            ->whereIn('id', array_keys($ids))
            ->get();
    }

    public static function canActFor(User $actor, int $principalId): bool
    {
        if ((int) $actor->id === $principalId) {
            return false;
        }
        $ids = self::walk([(int) $actor->id], 'acting_user_id', 'principal_user_id');

        return isset($ids[$principalId]);
    }

    /**
     * Ids of users currently acting (directly or through a chain) for any of $principalIds.
     *
     * @param  array<int>  $principalIds
     * @return array<int>
     */
    public static function actingUserIdsFor(array $principalIds): array
    {
        $principalIds = array_values(array_unique(array_map('intval', $principalIds)));
        if (empty($principalIds)) {
            return [];
        }
        $ids = self::walk($principalIds, 'principal_user_id', 'acting_user_id');
        foreach ($principalIds as $pid) {
            unset($ids[$pid]);
        }

        return array_keys($ids);
    }

    /**
     * Would linking $actingUserId -> $principalId create a loop (the principal already acts for the actor)?
     */
    public static function wouldCreateCycle(int $actingUserId, int $principalId): bool
    {
        $ids = self::walk([$principalId], 'acting_user_id', 'principal_user_id', false);

        return isset($ids[$actingUserId]);
    }

    /**
     * The real (logged-in) user when the current request runs in acting mode, else null.
     */
    public static function realUser(?Request $request = null): ?User
    {
        $request = $request ?: (app()->bound('request') ? request() : null);
        $real = $request?->attributes->get(self::REQUEST_ATTRIBUTE);

        return $real instanceof User ? $real : null;
    }

    public static function isActingRequest(?Request $request = null): bool
    {
        return self::realUser($request) !== null;
    }

    /**
     * Breadth-first walk over active acting links.
     *
     * @param  array<int>  $start
     * @return array<int, true> visited ids (including $start)
     */
    private static function walk(array $start, string $fromColumn, string $toColumn, bool $onlyActive = true): array
    {
        $visited = array_fill_keys($start, true);
        $frontier = $start;

        for ($depth = 0; $depth < self::MAX_CHAIN_DEPTH && ! empty($frontier); $depth++) {
            $query = ActingAssignment::query()->whereIn($fromColumn, $frontier);
            if ($onlyActive) {
                $query->active();
            } else {
                // Cycle checks look at every assignment that is not revoked and not already over
                $query->whereNull('revoked_at')
                    ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
            }

            $next = [];
            foreach ($query->pluck($toColumn) as $id) {
                $id = (int) $id;
                if (! isset($visited[$id])) {
                    $visited[$id] = true;
                    $next[] = $id;
                }
            }
            $frontier = $next;
        }

        return $visited;
    }
}
