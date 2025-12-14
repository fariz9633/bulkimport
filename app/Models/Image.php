<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Image extends Model
{
    use HasFactory;

    protected $fillable = [
        'upload_id',
        'imageable_type',
        'imageable_id',
        'variant',
        'path',
        'width',
        'height',
        'size',
        'mime_type',
    ];

    protected $casts = [
        'width' => 'integer',
        'height' => 'integer',
        'size' => 'integer',
    ];

    /**
     * Get the parent imageable model (product, etc.).
     */
    public function imageable()
    {
        return $this->morphTo();
    }

    /**
     * Get the upload that created this image.
     */
    public function upload()
    {
        return $this->belongsTo(Upload::class);
    }
}
