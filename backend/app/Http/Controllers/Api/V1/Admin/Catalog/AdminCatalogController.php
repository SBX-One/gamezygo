<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Catalog\AdminCatalogBulkUploadRequest;
use App\Http\Requests\Api\V1\Admin\Catalog\AdminCatalogDeleteRequest;
use App\Http\Requests\Api\V1\Admin\Catalog\AdminCatalogIndexRequest;
use App\Http\Requests\Api\V1\Admin\Catalog\AdminCatalogSteamDataRequest;
use App\Http\Requests\Api\V1\Admin\Catalog\AdminCatalogStoreRequest;
use App\Http\Requests\Api\V1\Admin\Catalog\AdminCatalogUpdateRequest;
use App\Http\Resources\Api\V1\Admin\Catalog\AdminCatalogArchiveStatusResource;
use App\Http\Resources\Api\V1\Admin\Catalog\AdminCatalogDetailResource;
use App\Http\Resources\Api\V1\Admin\Catalog\AdminCatalogItemResource;
use App\Services\Api\V1\Admin\Catalog\AdminCatalogService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\Response;

class AdminCatalogController extends Controller
{
    public function __construct(
        protected AdminCatalogService $catalogService
    ) {}

    /**
     * Display a listing of products with filters and pagination.
     */
    public function index(AdminCatalogIndexRequest $request): JsonResponse
    {
        $perPage = (int) $request->input('per_page', 10);
        $result = $this->catalogService->getCatalog($request->all(), $perPage, false);

        /** @var LengthAwarePaginator $paginator */
        $paginator = $result['paginator'];

        return response()->json([
            'success' => true,
            'message' => 'Products retrieved successfully',
            'data' => [
                'total_products' => $result['total_products'],
                'products' => AdminCatalogItemResource::collection($paginator->items()),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'from' => $paginator->firstItem(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'to' => $paginator->lastItem(),
                    'total' => $paginator->total(),
                ],
            ],
        ]);
    }

    /**
     * Display a listing of archived products.
     */
    public function archiveIndex(AdminCatalogIndexRequest $request): JsonResponse
    {
        $perPage = (int) $request->input('per_page', 10);
        $result = $this->catalogService->getCatalog($request->all(), $perPage, true);

        /** @var LengthAwarePaginator $paginator */
        $paginator = $result['paginator'];

        return response()->json([
            'success' => true,
            'message' => 'Products retrieved successfully',
            'data' => [
                'total_products' => $result['total_products'],
                'products' => AdminCatalogItemResource::collection($paginator->items()),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'from' => $paginator->firstItem(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'to' => $paginator->lastItem(),
                    'total' => $paginator->total(),
                ],
            ],
        ]);
    }

    /**
     * Store a newly created product in catalog.
     */
    public function store(AdminCatalogStoreRequest $request): JsonResponse
    {
        $thumbnail = $request->file('thumbnail') ?? $request->input('thumbnail') ?? $request->input('image_url');
        $product = $this->catalogService->storeProduct($request->validated(), $thumbnail);

        return response()->json([
            'success' => true,
            'message' => 'Product created successfully',
            'data' => (new AdminCatalogDetailResource($product))->resolve(),
        ], 201);
    }

    /**
     * Display the specified product.
     */
    public function show(int|string $id): JsonResponse
    {
        try {
            $product = $this->catalogService->getProduct($id);

            return response()->json([
                'success' => true,
                'message' => 'Product retrieved successfully',
                'data' => (new AdminCatalogDetailResource($product))->resolve(),
            ]);
        } catch (ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found.',
            ], 404);
        }
    }

    /**
     * Update the specified product in catalog.
     */
    public function update(AdminCatalogUpdateRequest $request, int|string $id): JsonResponse
    {
        try {
            $thumbnail = $request->file('thumbnail') ?? $request->input('thumbnail') ?? $request->input('image_url');
            $product = $this->catalogService->updateProduct($id, $request->validated(), $thumbnail);

            return response()->json([
                'success' => true,
                'message' => 'Product created successfully',
                'data' => (new AdminCatalogDetailResource($product))->resolve(),
            ]);
        } catch (ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found.',
            ], 404);
        }
    }

    /**
     * Bulk remove products from catalog.
     */
    public function destroy(AdminCatalogDeleteRequest $request): JsonResponse
    {
        $ids = array_map('intval', $request->input('ids', []));
        $result = $this->catalogService->deleteProducts($ids);

        return response()->json([
            'success' => true,
            'message' => 'Catalogs deleted successfully.',
            'data' => [
                'deleted_count' => $result['deleted_count'],
                'deleted_ids' => $result['deleted_ids'],
            ],
        ]);
    }

    /**
     * Toggle or set archive status for the specified product.
     */
    public function archiveStatus(int|string $productId): JsonResponse
    {
        try {
            $product = $this->catalogService->archiveProduct($productId);

            return response()->json([
                'success' => true,
                'message' => 'Product archived successfully',
                'data' => (new AdminCatalogArchiveStatusResource($product))->resolve(),
            ]);
        } catch (ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found.',
            ], 404);
        }
    }

    /**
     * Fetch game details from Steam URL for auto-filling catalog form.
     */
    public function fetchSteamData(AdminCatalogSteamDataRequest $request): JsonResponse
    {
        $steamUrl = $request->getSteamUrl();
        $data = $this->catalogService->fetchSteamData($steamUrl);

        if (! $data) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve game data from Steam URL. Please verify the URL and try again.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Steam game data retrieved successfully',
            'data' => $data,
        ]);
    }

    /**
     * Bulk upload products from CSV or spreadsheet file.
     */
    public function bulkUpload(AdminCatalogBulkUploadRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $result = $this->catalogService->bulkUploadProducts($file);

        return response()->json([
            'success' => true,
            'message' => "Bulk product import processed: {$result['success_count']} imported, {$result['failed_count']} failed.",
            'data' => $result,
        ], 200);
    }

    /**
     * Download CSV template for bulk product import.
     */
    public function downloadTemplate(): Response
    {
        $csv = $this->catalogService->getTemplateCsv();
        $filename = 'product_import_template.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
