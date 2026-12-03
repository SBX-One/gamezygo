<?php

namespace App\Services\Api\V1\User\Product;

use App\Models\GameCredential;
use App\Models\Product;
use App\Models\ProductGameAccount;
use App\Models\User;
use App\Repositories\Contracts\Api\V1\User\Product\ProductRepositoryInterface;
use App\Services\Cache\RedisCacheService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class ProductService
{
    public function __construct(
        protected ProductRepositoryInterface $productRepository,
        protected RedisCacheService $cacheService
    ) {}

    /**
     * Fetch products for guest view with filters and pagination.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getGuestProducts(array $filters): LengthAwarePaginator
    {
        $page = request()->get('page', 1);
        $cacheKey = 'products:guest:list:'.md5(json_encode($filters).":page:{$page}");

        return $this->cacheService->remember(
            $cacheKey,
            RedisCacheService::TTL_MEDIUM,
            fn () => $this->productRepository->getGuestProducts($filters),
            [RedisCacheService::TAG_PRODUCTS]
        );
    }

    /**
     * Fetch product detail by slug.
     *
     * @throws ModelNotFoundException
     */
    public function getProductDetail(string $slug): Product
    {
        $cacheKey = "products:detail:{$slug}";

        $product = $this->cacheService->remember(
            $cacheKey,
            RedisCacheService::TTL_LONG,
            fn () => $this->productRepository->findBySlug($slug),
            [RedisCacheService::TAG_PRODUCTS]
        );

        if (! $product) {
            throw new ModelNotFoundException('Product not found');
        }

        return $product;
    }

    /**
     * Fetch game credentials for a product owned by user.
     *
     * @return ProductGameAccount
     *
     * @throws ModelNotFoundException
     * @throws AuthorizationException
     */
    public function getProductCredentials(User $user, string $slug): object
    {
        $product = $this->productRepository->findBySlug($slug);

        if (! $product && is_numeric($slug)) {
            $product = Product::query()
                ->where('id', (int) $slug)
                ->whereNotIn('status', ['archive', 'archived', 'draft', 'unlisted', 'delist'])
                ->whereNull('archived_at')
                ->first();
        }

        if (! $product) {
            throw new ModelNotFoundException('Product not found');
        }

        if (! $this->productRepository->isUserOwnedProduct($user, $product)) {
            throw new AuthorizationException('You do not own this game');
        }

        // Data Isolation Shield: First check GameCredential allocated specifically to this user
        $credential = GameCredential::where('product_id', $product->id)
            ->where('assigned_to_user_id', $user->id)
            ->where('status', GameCredential::STATUS_SOLD)
            ->first();

        if ($credential) {
            return $credential;
        }

        $gameAccount = $this->productRepository->getGameAccount($product);

        if ($gameAccount) {
            return $gameAccount;
        }

        // Fallback for active bundle/subscription games: return an available GameCredential if ProductGameAccount is absent (BUG-086)
        if ($product->is_subscription_supported && $user->subscriptions()->where('status', 'active')->where('expired_at', '>', now())->exists()) {
            $availableCred = GameCredential::where('product_id', $product->id)
                ->where('status', GameCredential::STATUS_AVAILABLE)
                ->first();

            if ($availableCred) {
                return $availableCred;
            }
        }

        throw new ModelNotFoundException('Game credentials not available for this product');
    }

    /**
     * Retrieve available product filters including categories, launchers, statuses, price range, and sort options.
     *
     * @return array<string, mixed>
     */
    public function getProductFilters(): array
    {
        return $this->cacheService->remember(
            'products:filters',
            RedisCacheService::TTL_EXTENDED,
            fn () => $this->productRepository->getProductFilters(),
            [RedisCacheService::TAG_PRODUCTS]
        );
    }
}
