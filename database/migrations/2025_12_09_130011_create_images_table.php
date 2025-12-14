<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateImagesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('upload_id')->constrained('uploads')->onDelete('cascade');
            $table->morphs('imageable'); // polymorphic relation (already creates index)
            $table->string('variant')->default('original'); // original, 256, 512, 1024
            $table->string('path');
            $table->integer('width')->nullable();
            $table->integer('height')->nullable();
            $table->bigInteger('size');
            $table->string('mime_type');
            $table->timestamps();

            $table->index('variant');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('images');
    }
}
