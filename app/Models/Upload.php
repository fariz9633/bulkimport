<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Upload extends Model
{
    use HasFactory;

    protected $fillable = [
        'upload_id',
        'original_filename',
        'mime_type',
        'total_size',
        'uploaded_size',
        'total_chunks',
        'uploaded_chunks',
        'checksum',
        'status',
        'storage_path',
        'metadata',
    ];

    protected $casts = [
        'total_size' => 'integer',
        'uploaded_size' => 'integer',
        'total_chunks' => 'integer',
        'uploaded_chunks' => 'integer',
        'metadata' => 'array',
    ];

    /**
     * Get the chunks for the upload.
     */
    public function chunks()
    {
        return $this->hasMany(UploadChunk::class);
    }

    /**
     * Get the images generated from this upload.
     */
    public function images()
    {
        return $this->hasMany(Image::class);
    }

    /**
     * Check if upload is complete.
     */
    public function isComplete()
    {
        return $this->uploaded_chunks === $this->total_chunks && $this->status === 'completed';
    }
}
