<?php

namespace App\Repositories\Api\V1\User\Leaderboard;

use App\Models\User;
use App\Repositories\Contracts\Api\V1\User\Leaderboard\LeaderboardRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class LeaderboardRepository implements LeaderboardRepositoryInterface
{
    /**
     * Get paginated leaderboard based on period filter (monthly, weekly, lifetime).
     */
    public function getLeaderboard(string $period = 'monthly', int $perPage = 10): LengthAwarePaginator
    {
        $normalizedPeriod = strtolower($period);
        $query = User::query()->where('status', 'active');

        if ($normalizedPeriod === 'weekly') {
            $startDate = now()->startOfWeek();
            $query->withSum(['pointHistories as period_points' => function ($q) use ($startDate) {
                $q->where('created_at', '>=', $startDate);
            }], 'points');
            $query->orderByRaw('COALESCE(period_points, NULLIF(total_points, 0), points, 0) DESC');
        } elseif ($normalizedPeriod === 'monthly') {
            $startDate = now()->startOfMonth();
            $query->withSum(['pointHistories as period_points' => function ($q) use ($startDate) {
                $q->where('created_at', '>=', $startDate);
            }], 'points');
            $query->orderByRaw('COALESCE(period_points, NULLIF(total_points, 0), points, 0) DESC');
        } else {
            // lifetime / all_time
            $query->orderByRaw('COALESCE(NULLIF(total_points, 0), points, 0) DESC');
        }

        $paginator = $query->paginate($perPage);

        $startRank = ($paginator->currentPage() - 1) * $paginator->perPage() + 1;

        $items = collect($paginator->items())->map(function ($user, $index) use ($startRank) {
            $point = (int) ($user->period_points ?? $user->total_points ?: $user->points ?: 0);

            return [
                'rank' => $startRank + $index,
                'id' => $user->id,
                'name' => $user->name,
                'point' => $point,
                'points' => $point,
            ];
        });

        $paginator->setCollection($items);

        return $paginator;
    }
}
