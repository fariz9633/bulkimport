<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ImageProcessingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ImageController extends Controller
{
    protected $imageService;

    public function __construct(ImageProcessingService $imageService)
    {
        $this->imageService = $imageService;
    }

    /**
     * Attach image to product.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function attachToProduct(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|integer|exists:products,id',
            'upload_id' => 'required|integer|exists:uploads,id',
            'set_primary' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $product = $this->imageService->attachImageToProduct(
                $request->input('product_id'),
                $request->input('upload_id'),
                $request->input('set_primary', false)
            );

            return response()->json([
                'success' => true,
                'message' => 'Image attached to product',
                'product' => $product->load(['images', 'primaryImage']),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to attach image: ' . $e->getMessage(),
            ], 500);
        }
    }
}
