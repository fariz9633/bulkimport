<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UploadChunk extends Model
{
    use HasFactory;

    protected $fillable = [
        'upload_id',
        'chunk_number',
        'chunk_size',
        'checksum',
        'status',
    ];

    protected $casts = [
        'chunk_number' => 'integer',
        'chunk_size' => 'integer',
    ];

    /**
     * Get the upload that owns the chunk.
     */
    public function upload()
    {
        return $this->belongsTo(Upload::class);
    }
}
