<?php

namespace App\Services;

use App\Models\Image;
use App\Models\Product;
use App\Models\Upload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Facades\Image as InterventionImage;

class ImageProcessingService
{
    protected $variants = [256, 512, 1024];
    protected $imageStoragePath = 'images';

    /**
     * Process uploaded image and generate variants.
     *
     * @param Upload $upload
     * @param string|null $imageableType
     * @param int|null $imageableId
     * @return array
     */
    public function processImage(Upload $upload, ?string $imageableType = null, ?int $imageableId = null): array
    {
        if ($upload->status !== 'completed') {
            throw new \Exception("Upload is not completed");
        }

        if (!$upload->storage_path) {
            throw new \Exception("Upload file not found");
        }

        DB::beginTransaction();
        try {
            $images = [];
            
            // Get the uploaded file
            $fileContent = Storage::get($upload->storage_path);
            $img = InterventionImage::make($fileContent);
            
            $originalWidth = $img->width();
            $originalHeight = $img->height();
            $mimeType = $img->mime();

            // Store original image
            $originalImage = $this->storeImageVariant(
                $upload,
                $img,
                'original',
                $imageableType,
                $imageableId
            );
            $images[] = $originalImage;

            // Generate variants
            foreach ($this->variants as $size) {
                // Only create variant if original is larger
                if ($originalWidth > $size || $originalHeight > $size) {
                    $variantImg = InterventionImage::make($fileContent);
                    
                    // Resize maintaining aspect ratio
                    $variantImg->resize($size, $size, function ($constraint) {
                        $constraint->aspectRatio();
                        $constraint->upsize();
                    });

                    $variantImage = $this->storeImageVariant(
                        $upload,
                        $variantImg,
                        (string) $size,
                        $imageableType,
                        $imageableId
                    );
                    $images[] = $variantImage;
                }
            }

            DB::commit();

            return $images;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Store an image variant.
     *
     * @param Upload $upload
     * @param \Intervention\Image\Image $img
     * @param string $variant
     * @param string|null $imageableType
     * @param int|null $imageableId
     * @return Image
     */
    protected function storeImageVariant(
        Upload $upload,
        $img,
        string $variant,
        ?string $imageableType = null,
        ?int $imageableId = null
    ): Image {
        $extension = pathinfo($upload->original_filename, PATHINFO_EXTENSION);
        $filename = Str::uuid() . '_' . $variant . '.' . $extension;
        $path = "{$this->imageStoragePath}/{$filename}";

        // Encode and store
        $encodedImage = $img->encode($extension);
        Storage::put($path, $encodedImage);

        // Create image record
        $image = Image::create([
            'upload_id' => $upload->id,
            'imageable_type' => $imageableType,
            'imageable_id' => $imageableId,
            'variant' => $variant,
            'path' => $path,
            'width' => $img->width(),
            'height' => $img->height(),
            'size' => strlen($encodedImage),
            'mime_type' => $img->mime(),
        ]);

        return $image;
    }

    /**
     * Attach image to a product and optionally set as primary.
     *
     * @param int $productId
     * @param int $uploadId
     * @param bool $setPrimary
     * @return Product
     */
    public function attachImageToProduct(int $productId, int $uploadId, bool $setPrimary = false): Product
    {
        $product = Product::findOrFail($productId);
        $upload = Upload::findOrFail($uploadId);

        DB::beginTransaction();
        try {
            // Check if images already exist for this upload and product
            $existingImages = Image::where('upload_id', $upload->id)
                ->where('imageable_type', Product::class)
                ->where('imageable_id', $product->id)
                ->exists();

            if ($existingImages) {
                // Idempotent - already attached
                if ($setPrimary) {
                    $originalImage = Image::where('upload_id', $upload->id)
                        ->where('imageable_type', Product::class)
                        ->where('imageable_id', $product->id)
                        ->where('variant', 'original')
                        ->first();
                    
                    if ($originalImage && $product->primary_image_id !== $originalImage->id) {
                        $product->update(['primary_image_id' => $originalImage->id]);
                    }
                }
                
                DB::commit();
                return $product->fresh();
            }

            // Process and attach images
            $images = $this->processImage($upload, Product::class, $product->id);

            // Set primary image if requested
            if ($setPrimary) {
                $originalImage = collect($images)->firstWhere('variant', 'original');
                if ($originalImage) {
                    $product->update(['primary_image_id' => $originalImage->id]);
                }
            }

            DB::commit();

            return $product->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }
}

