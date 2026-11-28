<?php

namespace App\Http\Controllers\Api\V1\Admin\Instruction;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Instruction\AdminInstructionIndexRequest;
use App\Http\Requests\Api\V1\Admin\Instruction\AdminInstructionStoreRequest;
use App\Http\Requests\Api\V1\Admin\Instruction\AdminInstructionUpdateRequest;
use App\Repositories\Contracts\Api\V1\Admin\Instruction\AdminInstructionRepositoryInterface;
use App\Services\Storage\S3StorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminInstructionController extends Controller
{
    public function __construct(
        protected AdminInstructionRepositoryInterface $instructionRepository
    ) {}

    /**
     * List instruction templates with search, is_used filter, and pagination.
     */
    public function index(AdminInstructionIndexRequest $request): JsonResponse
    {
        $data = $this->instructionRepository->getInstructions($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Instructions retrieved successfully',
            'data' => $data,
        ]);
    }

    /**
     * Show single instruction template details.
     */
    public function show(int $instructionId): JsonResponse
    {
        $data = $this->instructionRepository->getInstructionById($instructionId);

        return response()->json([
            'success' => true,
            'message' => 'Instruction retrieved successfully',
            'data' => $data,
        ]);
    }

    /**
     * Create a new instruction template.
     */
    public function store(AdminInstructionStoreRequest $request): JsonResponse
    {
        $data = $this->instructionRepository->createInstruction($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Instruction template created successfully',
            'data' => $data,
        ], 201);
    }

    /**
     * Update instruction template by ID.
     */
    public function update(AdminInstructionUpdateRequest $request, int $instructionId): JsonResponse
    {
        $data = $this->instructionRepository->updateInstruction($instructionId, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Instruction template updated successfully',
            'data' => $data,
        ]);
    }

    /**
     * Delete instruction template by ID.
     */
    /**
     * Delete instruction template by ID.
     */
    public function destroy(int $instructionId): JsonResponse
    {
        $this->instructionRepository->deleteInstruction($instructionId);

        return response()->json([
            'success' => true,
            'message' => 'Instruction template deleted successfully',
            'data' => null,
        ]);
    }

    /**
     * Upload an instruction image to S3/cloud storage.
     */
    public function uploadImage(Request $request, S3StorageService $storageService): JsonResponse
    {
        $request->validate([
            'image' => ['required_without:file', 'nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
            'file' => ['required_without:image', 'nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
        ]);

        $file = $request->file('image') ?? $request->file('file');
        $url = $storageService->upload($file, 'instructions');

        return response()->json([
            'success' => true,
            'message' => 'Image uploaded successfully',
            'data' => [
                'url' => $url,
                'image_url' => $url,
            ],
            'url' => $url,
            'file' => [
                'url' => $url,
            ],
        ], 201);
    }
}
