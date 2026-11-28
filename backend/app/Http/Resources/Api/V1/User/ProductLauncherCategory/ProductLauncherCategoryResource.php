<?php

namespace App\Http\Resources\Api\V1\User\ProductLauncherCategory;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductLauncherCategoryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isArr = is_array($this->resource);

        return [
            'id' => $isArr ? $this->resource['id'] : $this->id,
            'name' => $isArr ? $this->resource['name'] : $this->name,
            'slug' => $isArr ? $this->resource['slug'] : $this->slug,
        ];
    }
}
