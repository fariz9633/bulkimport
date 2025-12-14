<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ChunkedUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ChunkedUploadController extends Controller
{
    protected $uploadService;

    public function __construct(ChunkedUploadService $uploadService)
    {
        $this->uploadService = $uploadService;
    }

    /**
     * Initialize a new chunked upload.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function initialize(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'filename' => 'required|string',
            'mime_type' => 'required|string',
            'total_size' => 'required|integer|min:1',
            'total_chunks' => 'required|integer|min:1',
            'checksum' => 'nullable|string',
            'metadata' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $upload = $this->uploadService->initializeUpload($request->all());

            return response()->json([
                'success' => true,
                'message' => 'Upload initialized',
                'upload' => $upload,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Initialization failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Upload a chunk.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function uploadChunk(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'upload_id' => 'required|string|exists:uploads,upload_id',
            'chunk_number' => 'required|integer|min:0',
            'chunk_data' => 'required',
            'checksum' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            // Handle file upload or base64 data
            $chunkData = $request->file('chunk_data')
                ? $request->file('chunk_data')->getRealPath()
                : $request->input('chunk_data');

            $result = $this->uploadService->uploadChunk(
                $request->input('upload_id'),
                $request->input('chunk_number'),
                $chunkData,
                $request->input('checksum')
            );

            return response()->json($result);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Chunk upload failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get upload status.
     *
     * @param string $uploadId
     * @return \Illuminate\Http\JsonResponse
     */
    public function status($uploadId)
    {
        try {
            $upload = $this->uploadService->getUploadStatus($uploadId);

            return response()->json([
                'success' => true,
                'upload' => $upload,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to get status: ' . $e->getMessage(),
            ], 404);
        }
    }

    /**
     * Get missing chunks for resume.
     *
     * @param string $uploadId
     * @return \Illuminate\Http\JsonResponse
     */
    public function missingChunks($uploadId)
    {
        try {
            $missingChunks = $this->uploadService->getMissingChunks($uploadId);

            return response()->json([
                'success' => true,
                'missing_chunks' => $missingChunks,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to get missing chunks: ' . $e->getMessage(),
            ], 404);
        }
    }
}
