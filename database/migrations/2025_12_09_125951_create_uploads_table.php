<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateUploadsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('uploads', function (Blueprint $table) {
            $table->id();
            $table->string('upload_id')->unique();
            $table->string('original_filename');
            $table->string('mime_type');
            $table->bigInteger('total_size');
            $table->bigInteger('uploaded_size')->default(0);
            $table->integer('total_chunks');
            $table->integer('uploaded_chunks')->default(0);
            $table->string('checksum')->nullable();
            $table->string('status')->default('pending'); // pending, uploading, completed, failed
            $table->string('storage_path')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index('upload_id');
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('uploads');
    }
}
