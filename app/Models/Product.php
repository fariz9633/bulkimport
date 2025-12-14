<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'sku',
        'name',
        'description',
        'price',
        'quantity',
        'primary_image_id',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'quantity' => 'integer',
    ];

    /**
     * Get the primary image for the product.
     */
    public function primaryImage()
    {
        return $this->belongsTo(Image::class, 'primary_image_id');
    }

    /**
     * Get all images for the product (polymorphic).
     */
    public function images()
    {
        return $this->morphMany(Image::class, 'imageable');
    }
}
