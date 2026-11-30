<?php

namespace App\Observers;

use App\Models\ProductInstruction;
use App\Services\Cache\RedisCacheService;

class ProductInstructionObserver
{
    public function __construct(
        protected RedisCacheService $cacheService
    ) {}

    public function saved(ProductInstruction $instruction): void
    {
        $this->cacheService->flushTags([
            RedisCacheService::TAG_PRODUCTS,
        ]);
    }

    public function deleted(ProductInstruction $instruction): void
    {
        $this->cacheService->flushTags([
            RedisCacheService::TAG_PRODUCTS,
        ]);
    }

    public function restored(ProductInstruction $instruction): void
    {
        $this->cacheService->flushTags([
            RedisCacheService::TAG_PRODUCTS,
        ]);
    }
}
