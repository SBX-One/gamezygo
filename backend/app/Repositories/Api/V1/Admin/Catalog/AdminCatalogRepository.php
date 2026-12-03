<?php

namespace App\Repositories\Api\V1\Admin\Catalog;

use App\Models\File;
use App\Models\GenreCategory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductGameAccount;
use App\Models\ProductInstruction;
use App\Models\ProductLauncherCategory;
use App\Models\ProductSpecificationRequirement;
use App\Repositories\Contracts\Api\V1\Admin\Catalog\AdminCatalogRepositoryInterface;
use App\Services\Cache\RedisCacheService;
use App\Services\Mail\EmailDispatcherService;
use App\Services\Storage\S3StorageService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminCatalogRepository implements AdminCatalogRepositoryInterface
{
    /**
     * Get filtered and paginated catalog list.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getCatalogList(array $filters = [], int $perPage = 10, bool $archiveOnly = false): LengthAwarePaginator
    {
        $query = Product::query()
            ->with([
                'genreCategories',
                'productLauncherCategory',
                'productInstruction',
                'files',
            ]);

        if ($archiveOnly) {
            $query->where(function ($q) {
                $q->where('status', 'archive')
                    ->orWhereNotNull('archived_at');
            });
        } else {
            // Exclude archived by default unless explicitly filtered
            if (empty($filters['status'])) {
                $query->where('status', '!=', 'archive')
                    ->whereNull('archived_at');
            }

            // Exclude pre-order products from regular /admin/catalog unless explicitly requested (BUG-080)
            if (! array_key_exists('is_pre_order', $filters) || $filters['is_pre_order'] === null || $filters['is_pre_order'] === '') {
                $query->where('is_pre_order', false);
            }
        }

        // Search keyword (by name, slug, description, or steam_url)
        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $searchPattern = '%'.strtolower($search).'%';
            $query->where(function ($q) use ($searchPattern) {
                $q->whereRaw('LOWER(name) LIKE ?', [$searchPattern])
                    ->orWhereRaw('LOWER(slug) LIKE ?', [$searchPattern])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$searchPattern])
                    ->orWhereRaw('LOWER(steam_url) LIKE ?', [$searchPattern]);
            });
        }

        // Filter by categories
        if (! empty($filters['category_ids']) && is_array($filters['category_ids'])) {
            $categoryIds = array_map('intval', $filters['category_ids']);
            $query->whereHas('genreCategories', function ($q) use ($categoryIds) {
                $q->whereIn('genre_categories.id', $categoryIds);
            });
        }

        // Filter by status
        if (! empty($filters['status'])) {
            $statuses = is_array($filters['status']) ? $filters['status'] : [$filters['status']];
            $query->where(function ($q) use ($statuses) {
                foreach ($statuses as $st) {
                    $normalized = strtolower(trim((string) $st));
                    if (in_array($normalized, ['active', 'actiive'])) {
                        $q->orWhere(function ($sub) {
                            $sub->whereNotIn('status', ['archive', 'draft'])
                                ->whereNull('archived_at');
                        });
                    } elseif ($normalized === 'draft') {
                        $q->orWhere('status', 'draft');
                    } elseif ($normalized === 'archive') {
                        $q->orWhere('status', 'archive')
                            ->orWhereNotNull('archived_at');
                    } elseif ($normalized === 'published' || $normalized === 'listing') {
                        $q->orWhereIn('status', ['listing', 'published'])
                            ->whereNull('archived_at');
                    } else {
                        $q->orWhere('status', $normalized);
                    }
                }
            });
        }

        // Filter by pre-order flag
        if (array_key_exists('is_pre_order', $filters) && $filters['is_pre_order'] !== null && $filters['is_pre_order'] !== '') {
            $isPreOrder = filter_var($filters['is_pre_order'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isPreOrder !== null) {
                $query->where('is_pre_order', $isPreOrder);
            }
        }

        // Filter by min price
        if (isset($filters['min_price']) && is_numeric($filters['min_price'])) {
            $minPrice = (int) $filters['min_price'];
            $query->where(function ($q) use ($minPrice) {
                $q->where('price', '>=', $minPrice)
                    ->orWhere(function ($sub) use ($minPrice) {
                        $sub->where('discount_price', '>', 0)
                            ->where('discount_price', '>=', $minPrice);
                    });
            });
        }

        // Filter by max price
        if (isset($filters['max_price']) && is_numeric($filters['max_price'])) {
            $maxPrice = (int) $filters['max_price'];
            $query->where(function ($q) use ($maxPrice) {
                $q->where(function ($sub) use ($maxPrice) {
                    $sub->where('discount_price', '>', 0)
                        ->where('discount_price', '<=', $maxPrice);
                })->orWhere(function ($sub) use ($maxPrice) {
                    $sub->where(function ($inner) {
                        $inner->whereNull('discount_price')->orWhere('discount_price', 0);
                    })->where('price', '<=', $maxPrice);
                });
            });
        }

        // Sort order
        $sortBy = (string) ($filters['sort_by'] ?? 'latest');
        match ($sortBy) {
            'oldest' => $query->orderBy('created_at', 'asc')->orderBy('id', 'asc'),
            'a_z' => $query->orderBy('name', 'asc')->orderBy('id', 'asc'),
            'z_a' => $query->orderBy('name', 'desc')->orderBy('id', 'desc'),
            'price_low' => $query->orderBy('price', 'asc')->orderBy('id', 'asc'),
            'price_high' => $query->orderBy('price', 'desc')->orderBy('id', 'desc'),
            default => $query->orderBy('created_at', 'desc')->orderBy('id', 'desc'),
        };

        $page = isset($filters['page']) ? (int) $filters['page'] : null;

        return $query->paginate(perPage: $perPage, page: $page);
    }

    /**
     * Get total non-archived products count.
     */
    public function getTotalProductCount(): int
    {
        return Product::query()
            ->where('status', '!=', 'archive')
            ->whereNull('archived_at')
            ->count();
    }

    /**
     * Find product by ID with all relations loaded.
     */
    public function findProduct(int|string $id): ?Product
    {
        return Product::query()
            ->with([
                'genreCategories',
                'productLauncherCategory',
                'productInstruction',
                'specificationRequirements',
                'gameAccount',
                'customSections',
                'files',
            ])
            ->find($id);
    }

    /**
     * Store new catalog product and related models.
     *
     * @param  array<string, mixed>  $data
     */
    public function createProduct(array $data, mixed $thumbnail = null): Product
    {
        $this->dropLegacyPostgresStatusCheck();

        return DB::transaction(function () use ($data, $thumbnail) {
            $productName = ! empty($data['name'])
              ? $data['name']
              : ('Steam Game '.($data['steam_app_id'] ?? rand(1000, 9999)));

            $slug = Str::slug($productName).'-'.Str::lower(Str::random(5));

            $launcherId = ! empty($data['launcher_ids'][0])
              ? (int) $data['launcher_ids'][0]
              : (ProductLauncherCategory::whereRaw('LOWER(name) = ?', ['steam'])->first()?->id
                ?? ProductLauncherCategory::first()?->id
                ?? ProductLauncherCategory::factory()->create(['name' => 'Steam', 'slug' => 'steam'])->id);

            $instructionId = ! empty($data['instruction_template_id'])
              ? (int) $data['instruction_template_id']
              : (ProductInstruction::first()?->id ?? ProductInstruction::factory()->create()->id);

            $priceInput = (int) ($data['price'] ?? 0);
            $originalPriceInput = ! empty($data['original_price']) ? (int) $data['original_price'] : $priceInput;

            $isPreOrder = (bool) ($data['is_pre_order'] ?? false);

            $product = Product::create([
                'name' => $productName,
                'slug' => $slug,
                'description' => $data['description'] ?? $productName,
                'price' => $originalPriceInput,
                'discount_price' => $priceInput < $originalPriceInput ? $priceInput : 0,
                'product_launcher_category_id' => $launcherId,
                'product_instruction_id' => $instructionId,
                'steam_url' => $data['steam_url'] ?? 'https://store.steampowered.com',
                'status' => ! empty($data['status']) ? $data['status'] : 'draft',
                'is_pre_order' => $isPreOrder,
                'is_subscription_supported' => false,
            ]);

            // Categories
            if (! empty($data['category_ids']) && is_array($data['category_ids'])) {
                $product->genreCategories()->sync($data['category_ids']);
            }

            // Promotion section
            if (! empty($data['promotion_section_id'])) {
                $product->customSections()->sync([$data['promotion_section_id']]);
            }

            // Game account (Do NOT save credentials for pre-order products as per FR-25 / BUG-016)
            if (! $product->is_pre_order) {
                if (! empty($data['game_account']['username']) || ! empty($data['game_account']['password'])) {
                    ProductGameAccount::create([
                        'product_id' => $product->id,
                        'username' => (string) ($data['game_account']['username'] ?? ''),
                        'password' => (string) ($data['game_account']['password'] ?? ''),
                    ]);
                }
            }

            // Specifications
            $this->syncSpecifications($product, $data['specifications'] ?? []);

            // Thumbnail file
            $this->attachThumbnail($product, $thumbnail);

            app(RedisCacheService::class)->flushTags([RedisCacheService::TAG_PRODUCTS]);

            return $this->findProduct($product->id) ?? $product;
        });
    }

    /**
     * Update catalog product and related models.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateProduct(Product $product, array $data, mixed $thumbnail = null): Product
    {
        $this->dropLegacyPostgresStatusCheck();
        $wasPreOrder = (bool) $product->is_pre_order;

        $updatedProduct = DB::transaction(function () use ($product, $data, $thumbnail) {
            $updateData = [];

            if (! empty($data['name'])) {
                $updateData['name'] = $data['name'];
            }

            if (isset($data['price'])) {
                $priceInput = (int) $data['price'];
                $originalPriceInput = ! empty($data['original_price']) ? (int) $data['original_price'] : (int) $product->price;

                $updateData['price'] = $originalPriceInput;
                $updateData['discount_price'] = $priceInput < $originalPriceInput ? $priceInput : 0;
            } elseif (isset($data['original_price'])) {
                $updateData['price'] = (int) $data['original_price'];
            }

            if (! empty($data['launcher_ids'][0])) {
                $updateData['product_launcher_category_id'] = (int) $data['launcher_ids'][0];
            }

            if (! empty($data['instruction_template_id'])) {
                $updateData['product_instruction_id'] = (int) $data['instruction_template_id'];
            }

            if (isset($data['steam_url'])) {
                $updateData['steam_url'] = $data['steam_url'];
            }

            if (! empty($data['status'])) {
                $updateData['status'] = $data['status'];
            }

            if (array_key_exists('is_pre_order', $data)) {
                $newIsPreOrder = (bool) $data['is_pre_order'];
                $targetStatus = $updateData['status'] ?? $product->status;

                // Prevent premature switch from pre-order to regular listed/published without credentials (BUG-017)
                if ($product->is_pre_order && ! $newIsPreOrder && in_array($targetStatus, ['listing', 'published'], true)) {
                    $hasCredentials = (! empty($data['game_account']['username']) && ! empty($data['game_account']['password']))
                        || $product->gameAccount()->exists();

                    if (! $hasCredentials) {
                        $newIsPreOrder = true;
                    }
                }

                $updateData['is_pre_order'] = $newIsPreOrder;
            }

            if (! empty($updateData)) {
                $product->update($updateData);

                // Remove product from customer carts if de-listed, archived, or drafted (BUG-014)
                if (isset($updateData['status']) && in_array($updateData['status'], ['archive', 'archived', 'draft', 'unlisted', 'delist'], true)) {
                    $product->usersCart()->detach();
                }
            }

            // Categories
            if (isset($data['category_ids']) && is_array($data['category_ids'])) {
                $product->genreCategories()->sync($data['category_ids']);
            }

            // Promotion section
            if (isset($data['promotion_section_id'])) {
                if (! empty($data['promotion_section_id'])) {
                    $product->customSections()->sync([$data['promotion_section_id']]);
                } else {
                    $product->customSections()->detach();
                }
            }

            // Game account (Do NOT save credentials for pre-order products as per FR-25 / BUG-016)
            $effectiveIsPreOrder = array_key_exists('is_pre_order', $updateData)
                ? (bool) $updateData['is_pre_order']
                : (bool) $product->is_pre_order;

            if (! $effectiveIsPreOrder) {
                if (isset($data['game_account'])) {
                    if (! empty($data['game_account']['username']) || ! empty($data['game_account']['password'])) {
                        ProductGameAccount::updateOrCreate(
                            ['product_id' => $product->id],
                            [
                                'username' => (string) ($data['game_account']['username'] ?? ''),
                                'password' => (string) ($data['game_account']['password'] ?? ''),
                            ]
                        );
                    }
                }
            }

            // Specifications
            if (isset($data['specifications']) && is_array($data['specifications'])) {
                $this->syncSpecifications($product, $data['specifications']);
            }

            // Thumbnail file
            if ($thumbnail !== null) {
                $this->attachThumbnail($product, $thumbnail);
            }

            return $this->findProduct($product->id) ?? $product;
        });

        app(RedisCacheService::class)->flushTags([RedisCacheService::TAG_PRODUCTS]);

        // Notify paid pre-order buyers when pre-order transitions to released/listed with credentials (BUG-059)
        if ($wasPreOrder && ! $updatedProduct->is_pre_order && in_array($updatedProduct->status, ['listing', 'published'], true)) {
            $account = $updatedProduct->gameAccount;
            if ($account) {
                $paidOrders = Order::whereIn('status', ['paid', 'settled', 'completed'])
                    ->whereHas('items', function ($q) use ($updatedProduct) {
                        $q->where('purchasable_type', Product::class)
                            ->where('purchasable_id', $updatedProduct->id);
                    })
                    ->with(['user', 'items.purchasable'])
                    ->get();

                $credentialsPayload = [[
                    'game_title' => $updatedProduct->name,
                    'username' => $account->username,
                    'password' => $account->password,
                    'access_token' => null,
                ]];

                $dispatcher = app(EmailDispatcherService::class);
                foreach ($paidOrders as $paidOrder) {
                    $dispatcher->sendOrderDeliveryNow($paidOrder, $credentialsPayload);
                }
            }
        }

        return $updatedProduct;
    }

    /**
     * Bulk delete products by IDs.
     *
     * @param  array<int>  $ids
     * @return array{deleted_count: int, deleted_ids: array<int>}
     */
    public function deleteProducts(array $ids): array
    {
        return DB::transaction(function () use ($ids) {
            $products = Product::whereIn('id', $ids)->get();
            $deletedIds = [];

            foreach ($products as $prod) {
                $deletedIds[] = (int) $prod->id;
                $prod->delete();
            }

            return [
                'deleted_count' => count($deletedIds),
                'deleted_ids' => $deletedIds,
            ];
        });
    }

    /**
     * Toggle or set archive status on a product.
     */
    public function archiveProduct(Product $product): Product
    {
        $isCurrentlyArchived = $product->status === 'archive' || ! empty($product->archived_at);

        if ($isCurrentlyArchived) {
            // Un-archive
            $product->update([
                'status' => 'published',
                'archived_at' => null,
            ]);
        } else {
            // Archive
            $product->update([
                'archived_at' => now(),
            ]);
        }

        return $product->fresh() ?? $product;
    }

    /**
     * Sync product specification requirements.
     *
     * @param  array<string, mixed>  $specifications
     */
    private function syncSpecifications(Product $product, array $specifications): void
    {
        if (empty($specifications)) {
            return;
        }

        ProductSpecificationRequirement::where('product_id', $product->id)->delete();

        if (! empty($specifications['minimum']) && is_array($specifications['minimum'])) {
            foreach ($specifications['minimum'] as $spec) {
                if (! empty($spec['type']) && ! empty($spec['value'])) {
                    ProductSpecificationRequirement::create([
                        'product_id' => $product->id,
                        'label' => (string) $spec['type'],
                        'requirement' => (string) $spec['value'],
                        'type' => 'minimum',
                    ]);
                }
            }
        }

        if (! empty($specifications['recommended']) && is_array($specifications['recommended'])) {
            foreach ($specifications['recommended'] as $spec) {
                if (! empty($spec['type']) && ! empty($spec['value'])) {
                    ProductSpecificationRequirement::create([
                        'product_id' => $product->id,
                        'label' => (string) $spec['type'],
                        'requirement' => (string) $spec['value'],
                        'type' => 'recommended',
                    ]);
                }
            }
        }
    }

    /**
     * Attach thumbnail to product files.
     */
    private function attachThumbnail(Product $product, mixed $thumbnail): void
    {
        if ($thumbnail instanceof UploadedFile) {
            $url = app(S3StorageService::class)->upload($thumbnail, 'products');

            $product->files()->delete();
            $product->files()->create([
                'file_name' => $thumbnail->getClientOriginalName(),
                'file_type' => $thumbnail->getClientMimeType() ?: 'image/jpeg',
                'file_path' => $url,
                'file_size' => $thumbnail->getSize(),
            ]);
        } elseif (is_string($thumbnail) && ! empty($thumbnail)) {
            $product->files()->delete();
            $product->files()->create([
                'file_name' => basename($thumbnail),
                'file_type' => 'image/jpeg',
                'file_path' => $thumbnail,
                'file_size' => 1024,
            ]);
        }
    }

    /**
     * Ensure legacy PostgreSQL check constraint on status column is dropped.
     */
    private function dropLegacyPostgresStatusCheck(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            try {
                DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_status_check');
            } catch (\Throwable $e) {
                // Silently ignore if insufficient permission or table doesn't exist
            }
        }
    }

    /**
     * Bulk upload catalog products from a CSV/spreadsheet file.
     *
     * @return array<string, mixed>
     */
    public function bulkUploadProducts(UploadedFile $file): array
    {
        $this->dropLegacyPostgresStatusCheck();

        $handle = fopen($file->getRealPath(), 'r');
        if (! $handle) {
            throw new \InvalidArgumentException('Unable to open uploaded file.');
        }

        // Detect delimiter (comma, semicolon, or tab)
        $firstLine = fgets($handle);
        rewind($handle);
        $delimiter = ',';
        if ($firstLine !== false) {
            if (substr_count($firstLine, "\t") > substr_count($firstLine, ',') && substr_count($firstLine, "\t") > substr_count($firstLine, ';')) {
                $delimiter = "\t";
            } elseif (substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
                $delimiter = ';';
            }
        }

        // Read header row
        $rawHeader = fgetcsv($handle, 0, $delimiter);
        if (! $rawHeader || empty(array_filter($rawHeader))) {
            fclose($handle);
            throw new \InvalidArgumentException('The uploaded CSV file is empty or missing headers.');
        }

        // Normalize header map
        $headerMap = [];
        foreach ($rawHeader as $index => $colName) {
            $cleanCol = strtolower(trim((string) $colName));
            $cleanCol = str_replace([' ', '-', '.'], '_', $cleanCol);
            // Remove BOM if present on first column
            $cleanCol = preg_replace('/[\x00-\x1F\x80-\xFF]/', '', $cleanCol);
            $headerMap[$cleanCol] = $index;
        }

        $successCount = 0;
        $failedCount = 0;
        $errors = [];
        $importedProducts = [];
        $rowNumber = 1;

        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rowNumber++;

            // Skip completely empty row
            if (empty(array_filter($row))) {
                continue;
            }

            $name = isset($headerMap['name']) ? trim((string) ($row[$headerMap['name']] ?? '')) : '';
            $priceStr = isset($headerMap['price']) ? trim((string) ($row[$headerMap['price']] ?? '')) : '';

            // Validate required name & price
            if ($name === '') {
                $failedCount++;
                $errors[] = [
                    'row' => $rowNumber,
                    'name' => $name,
                    'error' => 'Product name is required.',
                ];

                continue;
            }

            $priceClean = preg_replace('/[^0-9]/', '', $priceStr);
            if ($priceClean === '') {
                $failedCount++;
                $errors[] = [
                    'row' => $rowNumber,
                    'name' => $name,
                    'error' => 'Valid numeric price is required.',
                ];

                continue;
            }
            $price = (int) $priceClean;

            $originalPriceStr = isset($headerMap['original_price']) ? trim((string) ($row[$headerMap['original_price']] ?? '')) : '';
            $originalPriceClean = preg_replace('/[^0-9]/', '', $originalPriceStr);
            $originalPrice = $originalPriceClean !== '' ? (int) $originalPriceClean : $price;

            $status = isset($headerMap['status']) ? strtolower(trim((string) ($row[$headerMap['status']] ?? 'draft'))) : 'draft';
            if (! in_array($status, ['draft', 'listing', 'published', 'archive'])) {
                $status = 'draft';
            }

            $categoriesStr = isset($headerMap['categories']) ? trim((string) ($row[$headerMap['categories']] ?? '')) : '';
            if ($categoriesStr === '' && isset($headerMap['category'])) {
                $categoriesStr = trim((string) ($row[$headerMap['category']] ?? ''));
            }

            $launcherStr = isset($headerMap['launcher']) ? trim((string) ($row[$headerMap['launcher']] ?? '')) : '';
            $steamUrl = isset($headerMap['steam_url']) ? trim((string) ($row[$headerMap['steam_url']] ?? '')) : '';
            $description = isset($headerMap['description']) ? trim((string) ($row[$headerMap['description']] ?? '')) : '';

            $username = isset($headerMap['game_account_username']) ? trim((string) ($row[$headerMap['game_account_username']] ?? '')) : '';
            $password = isset($headerMap['game_account_password']) ? trim((string) ($row[$headerMap['game_account_password']] ?? '')) : '';

            $subSupportedRaw = isset($headerMap['is_subscription_supported']) ? strtolower(trim((string) ($row[$headerMap['is_subscription_supported']] ?? '0'))) : '0';
            $isSubSupported = in_array($subSupportedRaw, ['1', 'true', 'yes', 'ya'], true);

            $preOrderRaw = isset($headerMap['is_pre_order']) ? strtolower(trim((string) ($row[$headerMap['is_pre_order']] ?? '0'))) : '0';
            $isPreOrder = in_array($preOrderRaw, ['1', 'true', 'yes', 'ya'], true);

            // Validation for published products: username and password required (unless pre-order)
            if ($status === 'published' && ! $isPreOrder && ($username === '' || $password === '')) {
                $failedCount++;
                $errors[] = [
                    'row' => $rowNumber,
                    'name' => $name,
                    'error' => 'Game account username and password are required to publish the product directly.',
                ];

                continue;
            }

            try {
                DB::beginTransaction();

                // Resolve launcher
                $launcherId = null;
                if ($launcherStr !== '') {
                    $launcher = ProductLauncherCategory::whereRaw('LOWER(name) = ?', [strtolower($launcherStr)])
                        ->orWhereRaw('LOWER(slug) = ?', [Str::slug($launcherStr)])
                        ->first();
                    if ($launcher) {
                        $launcherId = $launcher->id;
                    }
                }
                if (! $launcherId) {
                    $launcher = ProductLauncherCategory::firstOrCreate(
                        ['slug' => 'steam'],
                        ['name' => 'Steam']
                    );
                    $launcherId = $launcher->id;
                }

                // Instruction
                $instructionId = ProductInstruction::first()?->id ?? ProductInstruction::factory()->create()->id;

                // Resolve categories
                $categoryIds = [];
                if ($categoriesStr !== '') {
                    $catParts = preg_split('/[,;|]/', $categoriesStr);
                    foreach ($catParts as $catPart) {
                        $catTrimmed = trim($catPart);
                        if ($catTrimmed === '') {
                            continue;
                        }
                        $catSlug = Str::slug($catTrimmed);
                        $genreCat = GenreCategory::whereRaw('LOWER(name) = ?', [strtolower($catTrimmed)])
                            ->orWhereRaw('LOWER(slug) = ?', [$catSlug])
                            ->first();
                        if (! $genreCat) {
                            $genreCat = GenreCategory::create([
                                'name' => $catTrimmed,
                                'slug' => $catSlug,
                            ]);
                        }
                        $categoryIds[] = $genreCat->id;
                    }
                }

                $slug = Str::slug($name).'-'.Str::lower(Str::random(5));

                $product = Product::create([
                    'name' => $name,
                    'slug' => $slug,
                    'description' => $description !== '' ? $description : $name,
                    'price' => $originalPrice,
                    'discount_price' => $price < $originalPrice ? $price : 0,
                    'product_launcher_category_id' => $launcherId,
                    'product_instruction_id' => $instructionId,
                    'steam_url' => $steamUrl !== '' ? $steamUrl : 'https://store.steampowered.com',
                    'status' => $status,
                    'is_pre_order' => $isPreOrder,
                    'is_subscription_supported' => $isSubSupported,
                ]);

                if (! empty($categoryIds)) {
                    $product->genreCategories()->sync(array_unique($categoryIds));
                }

                // Account credentials (only if not pre-order)
                if (! $isPreOrder && ($username !== '' || $password !== '')) {
                    ProductGameAccount::create([
                        'product_id' => $product->id,
                        'username' => $username,
                        'password' => $password,
                    ]);
                }

                DB::commit();

                $successCount++;
                $importedProducts[] = [
                    'id' => $product->id,
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'price' => $price,
                    'status' => $product->status,
                    'is_pre_order' => (bool) $product->is_pre_order,
                ];
            } catch (\Throwable $e) {
                DB::rollBack();
                $failedCount++;
                $errors[] = [
                    'row' => $rowNumber,
                    'name' => $name,
                    'error' => $e->getMessage(),
                ];
            }
        }

        fclose($handle);

        return [
            'total_rows' => $successCount + $failedCount,
            'success_count' => $successCount,
            'failed_count' => $failedCount,
            'imported' => $importedProducts,
            'errors' => $errors,
        ];
    }

    /**
     * Get product CSV template content.
     */
    public function getTemplateCsv(): string
    {
        return "name,price,original_price,status,categories,launcher,steam_url,description,game_account_username,game_account_password,is_subscription_supported,is_pre_order\n"
          ."\"Black Myth: Wukong\",150000,350000,listing,\"Action, RPG\",Steam,https://store.steampowered.com/app/2358720/Black_Myth_Wukong/,\"Akun sharing Gamezygo region Indonesia\",wukong_acc01,PassWord123!,0,0\n"
          ."\"Cyberpunk 2077: Phantom Liberty\",120000,299000,published,\"Action, Open World, Sci-Fi\",Steam,https://store.steampowered.com/app/1091500/Cyberpunk_2077/,\"DLC Phantom Liberty included\",cyber_agent99,SecretPass789,1,0\n"
          ."\"Grand Theft Auto VI\",350000,899000,listing,\"Action, Open World\",Steam,,Pre-order antrian rilis Gamezygo,,,0,1\n"
          ."\"Hollow Knight: Silksong\",75000,120000,draft,\"Metroidvania, Indie, Souls-like\",Steam,https://store.steampowered.com/app/1030300/Hollow_Knight_Silksong/,\"Draft katalog game\",,,0,0\n";
    }
}
