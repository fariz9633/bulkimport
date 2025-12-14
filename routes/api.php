<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:api')->get('/user', function (Request $request) {
    return $request->user();
});

// Product Import Routes
Route::post('/products/import', [App\Http\Controllers\Api\ProductImportController::class, 'import']);
Route::get('/products/import/{jobId}/status', [App\Http\Controllers\Api\ProductImportController::class, 'status']);

// Chunked Upload Routes
Route::post('/uploads/initialize', [App\Http\Controllers\Api\ChunkedUploadController::class, 'initialize']);
Route::post('/uploads/chunk', [App\Http\Controllers\Api\ChunkedUploadController::class, 'uploadChunk']);
Route::get('/uploads/{uploadId}/status', [App\Http\Controllers\Api\ChunkedUploadController::class, 'status']);
Route::get('/uploads/{uploadId}/missing-chunks', [App\Http\Controllers\Api\ChunkedUploadController::class, 'missingChunks']);

// Image Routes
Route::post('/images/attach-to-product', [App\Http\Controllers\Api\ImageController::class, 'attachToProduct']);
