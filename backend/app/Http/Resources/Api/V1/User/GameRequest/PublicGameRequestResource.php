<?php

namespace App\Http\Resources\Api\V1\User\GameRequest;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class PublicGameRequestResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = null;
        try {
            $user = $request->user('api') ?? auth('api')->user() ?? $request->user('sanctum') ?? auth('sanctum')->user() ?? $request->user();
        } catch (Throwable) {
            $user = null;
        }

        $isUpvoted = false;
        if ($user) {
            if ($this->user_id === $user->id) {
                $isUpvoted = true;
            } elseif (Schema::hasTable('game_request_users')) {
                $isUpvoted = DB::table('game_request_users')
                    ->where('game_request_id', $this->id)
                    ->where('user_id', $user->id)
                    ->exists();
            }
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'steam_url' => $this->steam_url,
            'request_count' => (int) ($this->request_count ?? 1),
            'is_upvoted' => $isUpvoted,
            'status' => $this->status,
            'note' => $this->note,
            'admin_note' => $this->admin_note,
            'product_id' => $this->product_id,
            'product_slug' => $this->product?->slug,
            'created_at' => $this->created_at ? $this->created_at->toIso8601String() : null,
            'updated_at' => $this->updated_at ? $this->updated_at->toIso8601String() : null,
        ];
    }
}
