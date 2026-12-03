<?php

namespace App\Repositories\Api\V1\Admin\GameRequest;

use App\Mail\GameRequestStatusMail;
use App\Models\GameRequest;
use App\Repositories\Contracts\Api\V1\Admin\GameRequest\AdminGameRequestRepositoryInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AdminGameRequestRepository implements AdminGameRequestRepositoryInterface
{
    /**
     * Get list of pinned and requested games with pagination and filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getGameRequests(array $filters): array
    {
        $status = $filters['status'] ?? null;
        $sortBy = $filters['sort_by'] ?? 'most_requested';
        $perPage = (int) ($filters['per_page'] ?? 10);
        $page = (int) ($filters['page'] ?? 1);

        // 1. Pinned games query
        $pinnedQuery = GameRequest::query()->where('is_pinned', true);
        if ($status && $status !== 'all') {
            $pinnedQuery->where('status', $status);
        }
        $pinnedItems = $pinnedQuery
            ->orderByDesc('request_count')
            ->orderByDesc('created_at')
            ->get();

        $pinnedData = $pinnedItems->map(function ($item) {
            return [
                'id' => $item->id,
                'product_name' => $item->product_name ?? $item->name,
                'total_requests' => (int) ($item->request_count ?? 1),
                'first_requested_at' => $item->created_at ? $item->created_at->toISOString() : null,
                'steam_url' => $item->steam_url,
                'status' => $item->status,
                'is_pinned' => (bool) $item->is_pinned,
            ];
        })->values()->all();

        // 2. Unpinned requested games query
        $requestedQuery = GameRequest::query()->where('is_pinned', false);
        if ($status && $status !== 'all') {
            $requestedQuery->where('status', $status);
        }

        if ($sortBy === 'latest') {
            $requestedQuery->orderByDesc('created_at');
        } elseif ($sortBy === 'oldest') {
            $requestedQuery->orderBy('created_at');
        } else {
            $requestedQuery->orderByDesc('request_count')->orderByDesc('created_at');
        }

        $paginator = $requestedQuery->paginate($perPage, ['*'], 'page', $page);

        $requestedData = collect($paginator->items())->map(function ($item) {
            return [
                'id' => $item->id,
                'product_name' => $item->product_name ?? $item->name,
                'total_requests' => (int) ($item->request_count ?? 1),
                'first_requested_at' => $item->created_at ? $item->created_at->toISOString() : null,
                'steam_url' => $item->steam_url,
                'status' => $item->status,
                'is_pinned' => (bool) $item->is_pinned,
            ];
        })->values()->all();

        $totalRequestsCount = count($pinnedData) + $paginator->total();

        return [
            'total_requests' => $totalRequestsCount,
            'pinned_games' => [
                'total' => count($pinnedData),
                'items' => $pinnedData,
            ],
            'requested_games' => [
                'total' => $paginator->total(),
                'items' => $requestedData,
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'from' => $paginator->firstItem(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'to' => $paginator->lastItem(),
                    'total' => $paginator->total(),
                ],
            ],
        ];
    }

    /**
     * Get single game request detail by ID.
     *
     * @return array<string, mixed>
     */
    public function getGameRequestById(int $id): array
    {
        $item = GameRequest::findOrFail($id);

        return [
            'id' => $item->id,
            'product_name' => $item->product_name ?? $item->name,
            'steam_url' => $item->steam_url,
            'total_requests' => (int) ($item->request_count ?? 1),
            'status' => $item->status,
            'is_pinned' => (bool) $item->is_pinned,
            'first_requested_at' => $item->created_at ? $item->created_at->toISOString() : null,
            'last_requested_at' => $item->last_requested_at ? $item->last_requested_at->toISOString() : ($item->updated_at ? $item->updated_at->toISOString() : null),
            'reviewed_at' => $item->reviewed_at ? $item->reviewed_at->toISOString() : null,
            'product_id' => $item->product_id,
        ];
    }

    /**
     * Toggle pin status for a game request.
     *
     * @return array<string, mixed>
     */
    public function togglePin(int $id): array
    {
        $item = GameRequest::findOrFail($id);
        $item->is_pinned = ! $item->is_pinned;
        $item->save();

        return [
            'item' => [
                'id' => $item->id,
                'product_name' => $item->product_name ?? $item->name,
                'status' => $item->status,
                'is_pinned' => (bool) $item->is_pinned,
            ],
            'is_pinned' => (bool) $item->is_pinned,
        ];
    }

    /**
     * Bulk update status for multiple game requests.
     *
     * @param  array<int>  $requestIds
     * @return array<string, mixed>
     */
    public function updateStatus(array $requestIds, string $status): array
    {
        $normalized = strtolower($status);
        $updateData = ['status' => $status];
        if (in_array($normalized, ['accepted', 'reviewed'], true)) {
            $updateData['reviewed_at'] = now();
        }

        GameRequest::whereIn('id', $requestIds)->update($updateData);

        if (in_array($normalized, ['accepted', 'declined', 'rejected'], true)) {
            $this->notifyRequesters($requestIds, $normalized);
        }

        return [
            'total_updated' => count($requestIds),
            'status' => $status,
            'updated_ids' => array_map('intval', array_values($requestIds)),
        ];
    }

    /**
     * Notify requesters via email when a game request is accepted or declined.
     * Applies 50% randomized sampling for high-demand requests (>= 10 requesters).
     *
     * @param  array<int>  $requestIds
     */
    protected function notifyRequesters(array $requestIds, string $status): void
    {
        $hasPivot = Schema::hasTable('game_request_users');
        $relations = $hasPivot ? ['user', 'voters'] : ['user'];

        $gameRequests = GameRequest::with($relations)
            ->whereIn('id', $requestIds)
            ->get();

        foreach ($gameRequests as $gameRequest) {
            $recipients = collect();

            if ($gameRequest->user && ! empty($gameRequest->user->email)) {
                $recipients->push($gameRequest->user);
            }

            if ($hasPivot && $gameRequest->relationLoaded('voters')) {
                foreach ($gameRequest->voters as $voter) {
                    if (! empty($voter->email)) {
                        $recipients->push($voter);
                    }
                }
            }

            $uniqueRecipients = $recipients->unique('email')->values();

            if ($uniqueRecipients->isEmpty()) {
                continue;
            }

            // High-demand randomized 50% notification (TC-98)
            if ($uniqueRecipients->count() >= 10) {
                $sampleSize = (int) ceil($uniqueRecipients->count() / 2);
                $uniqueRecipients = $uniqueRecipients->random($sampleSize);
            }

            foreach ($uniqueRecipients as $recipient) {
                try {
                    Mail::to($recipient->email)->send(new GameRequestStatusMail($gameRequest, $status));
                } catch (Throwable $e) {
                    Log::error("Failed to send game request status email to {$recipient->email}: ".$e->getMessage(), [
                        'game_request_id' => $gameRequest->id,
                        'status' => $status,
                    ]);
                }
            }
        }
    }
}
