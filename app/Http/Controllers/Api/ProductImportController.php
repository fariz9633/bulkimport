<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessCsvImport;
use App\Models\ImportJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ProductImportController extends Controller
{
    /**
     * Import products from CSV file (queued).
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function import(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'file' => 'required|file|mimes:csv,txt|max:102400', // 100MB max
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $file = $request->file('file');
            $jobId = Str::uuid()->toString();

            // Store the file temporarily
            $filePath = $file->store('imports', 'local');
            $fullPath = Storage::path($filePath);

            // Create import job record
            $importJob = ImportJob::create([
                'job_id' => $jobId,
                'filename' => $file->getClientOriginalName(),
                'status' => 'pending',
            ]);

            // Dispatch the job to queue
            ProcessCsvImport::dispatch($jobId, $fullPath);

            return response()->json([
                'success' => true,
                'message' => 'CSV import queued for processing',
                'job_id' => $jobId,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Import failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get import job status.
     *
     * @param string $jobId
     * @return \Illuminate\Http\JsonResponse
     */
    public function status($jobId)
    {
        $importJob = ImportJob::where('job_id', $jobId)->first();

        if (!$importJob) {
            return response()->json([
                'success' => false,
                'message' => 'Import job not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'job' => [
                'job_id' => $importJob->job_id,
                'filename' => $importJob->filename,
                'status' => $importJob->status,
                'progress_percentage' => $importJob->progress_percentage,
                'total_rows' => $importJob->total_rows,
                'processed_rows' => $importJob->processed_rows,
                'imported_count' => $importJob->imported_count,
                'updated_count' => $importJob->updated_count,
                'invalid_count' => $importJob->invalid_count,
                'duplicate_count' => $importJob->duplicate_count,
                'errors' => $importJob->errors,
                'started_at' => $importJob->started_at,
                'completed_at' => $importJob->completed_at,
                'is_complete' => $importJob->isComplete(),
            ],
        ]);
    }
}
