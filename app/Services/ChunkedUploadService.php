<?php

namespace App\Services;

use App\Models\Upload;
use App\Models\UploadChunk;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ChunkedUploadService
{
    protected $chunkStoragePath = 'chunks';
    protected $uploadStoragePath = 'uploads';

    /**
     * Initialize a new chunked upload.
     *
     * @param array $data
     * @return Upload
     */
    public function initializeUpload(array $data): Upload
    {
        $uploadId = Str::uuid()->toString();

        $upload = Upload::create([
            'upload_id' => $uploadId,
            'original_filename' => $data['filename'],
            'mime_type' => $data['mime_type'],
            'total_size' => $data['total_size'],
            'total_chunks' => $data['total_chunks'],
            'checksum' => $data['checksum'] ?? null,
            'status' => 'pending',
            'metadata' => $data['metadata'] ?? [],
        ]);

        return $upload;
    }

    /**
     * Upload a chunk.
     *
     * @param string $uploadId
     * @param int $chunkNumber
     * @param string $chunkData (base64 encoded or file path)
     * @param string $chunkChecksum
     * @return array
     */
    public function uploadChunk(string $uploadId, int $chunkNumber, $chunkData, string $chunkChecksum): array
    {
        $upload = Upload::where('upload_id', $uploadId)->firstOrFail();

        // Validate chunk number
        if ($chunkNumber < 0 || $chunkNumber >= $upload->total_chunks) {
            throw new \Exception("Invalid chunk number: {$chunkNumber}");
        }

        DB::beginTransaction();
        try {
            // Check if chunk already exists
            $existingChunk = UploadChunk::where('upload_id', $upload->id)
                ->where('chunk_number', $chunkNumber)
                ->first();

            if ($existingChunk && $existingChunk->status === 'uploaded') {
                // Verify checksum matches
                if ($existingChunk->checksum !== $chunkChecksum) {
                    throw new \Exception("Chunk checksum mismatch. Upload corrupted.");
                }
                
                DB::commit();
                return [
                    'success' => true,
                    'message' => 'Chunk already uploaded',
                    'chunk' => $existingChunk,
                    'upload' => $upload->fresh(),
                ];
            }

            // Handle chunk data (could be base64 or file)
            if (is_string($chunkData) && strpos($chunkData, 'data:') === 0) {
                // Base64 encoded data
                $chunkData = $this->decodeBase64Data($chunkData);
            } elseif (is_file($chunkData)) {
                // File path
                $chunkData = file_get_contents($chunkData);
            }

            // Verify checksum
            $actualChecksum = hash('sha256', $chunkData);
            if ($actualChecksum !== $chunkChecksum) {
                throw new \Exception("Chunk checksum mismatch. Expected: {$chunkChecksum}, Got: {$actualChecksum}");
            }

            $chunkSize = strlen($chunkData);

            // Store chunk temporarily
            $chunkPath = "{$this->chunkStoragePath}/{$uploadId}/{$chunkNumber}";
            Storage::put($chunkPath, $chunkData);

            // Create or update chunk record
            if ($existingChunk) {
                $existingChunk->update([
                    'chunk_size' => $chunkSize,
                    'checksum' => $chunkChecksum,
                    'status' => 'uploaded',
                ]);
                $chunk = $existingChunk;
            } else {
                $chunk = UploadChunk::create([
                    'upload_id' => $upload->id,
                    'chunk_number' => $chunkNumber,
                    'chunk_size' => $chunkSize,
                    'checksum' => $chunkChecksum,
                    'status' => 'uploaded',
                ]);
            }

            // Update upload progress
            $uploadedChunks = UploadChunk::where('upload_id', $upload->id)
                ->where('status', 'uploaded')
                ->count();

            $uploadedSize = UploadChunk::where('upload_id', $upload->id)
                ->where('status', 'uploaded')
                ->sum('chunk_size');

            $upload->update([
                'uploaded_chunks' => $uploadedChunks,
                'uploaded_size' => $uploadedSize,
                'status' => $uploadedChunks === $upload->total_chunks ? 'uploading' : 'pending',
            ]);

            DB::commit();

            // If all chunks uploaded, assemble the file
            if ($uploadedChunks === $upload->total_chunks) {
                $this->assembleFile($upload);
            }

            return [
                'success' => true,
                'message' => 'Chunk uploaded successfully',
                'chunk' => $chunk,
                'upload' => $upload->fresh(),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Assemble all chunks into final file.
     *
     * @param Upload $upload
     * @return void
     */
    protected function assembleFile(Upload $upload): void
    {
        DB::beginTransaction();
        try {
            $chunks = UploadChunk::where('upload_id', $upload->id)
                ->orderBy('chunk_number')
                ->get();

            if ($chunks->count() !== $upload->total_chunks) {
                throw new \Exception("Not all chunks are uploaded");
            }

            // Create final file path
            $extension = pathinfo($upload->original_filename, PATHINFO_EXTENSION);
            $filename = Str::uuid() . '.' . $extension;
            $finalPath = "{$this->uploadStoragePath}/{$filename}";

            // Assemble chunks
            $tempFile = tempnam(sys_get_temp_dir(), 'upload_');
            $handle = fopen($tempFile, 'wb');

            foreach ($chunks as $chunk) {
                $chunkPath = "{$this->chunkStoragePath}/{$upload->upload_id}/{$chunk->chunk_number}";
                $chunkData = Storage::get($chunkPath);
                fwrite($handle, $chunkData);
            }

            fclose($handle);

            // Verify final file checksum if provided
            if ($upload->checksum) {
                $actualChecksum = hash_file('sha256', $tempFile);
                if ($actualChecksum !== $upload->checksum) {
                    unlink($tempFile);
                    throw new \Exception("Final file checksum mismatch. Upload corrupted.");
                }
            }

            // Move to final storage
            Storage::put($finalPath, file_get_contents($tempFile));
            unlink($tempFile);

            // Update upload record
            $upload->update([
                'storage_path' => $finalPath,
                'status' => 'completed',
            ]);

            // Clean up chunks
            foreach ($chunks as $chunk) {
                $chunkPath = "{$this->chunkStoragePath}/{$upload->upload_id}/{$chunk->chunk_number}";
                Storage::delete($chunkPath);
            }

            // Clean up chunk directory
            Storage::deleteDirectory("{$this->chunkStoragePath}/{$upload->upload_id}");

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Decode base64 data.
     *
     * @param string $data
     * @return string
     */
    protected function decodeBase64Data(string $data): string
    {
        // Remove data URI scheme if present
        if (preg_match('/^data:([^;]+);base64,(.+)$/', $data, $matches)) {
            return base64_decode($matches[2]);
        }

        return base64_decode($data);
    }

    /**
     * Get upload status.
     *
     * @param string $uploadId
     * @return Upload
     */
    public function getUploadStatus(string $uploadId): Upload
    {
        return Upload::where('upload_id', $uploadId)
            ->with('chunks')
            ->firstOrFail();
    }

    /**
     * Resume upload - get list of missing chunks.
     *
     * @param string $uploadId
     * @return array
     */
    public function getMissingChunks(string $uploadId): array
    {
        $upload = Upload::where('upload_id', $uploadId)->firstOrFail();

        $uploadedChunks = UploadChunk::where('upload_id', $upload->id)
            ->where('status', 'uploaded')
            ->pluck('chunk_number')
            ->toArray();

        $allChunks = range(0, $upload->total_chunks - 1);
        $missingChunks = array_diff($allChunks, $uploadedChunks);

        return array_values($missingChunks);
    }
}
