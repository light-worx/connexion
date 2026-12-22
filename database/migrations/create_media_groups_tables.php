<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_groups', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->boolean('slideshow')->default(true);                  // advance by itself?
            $table->unsignedSmallInteger('interval_seconds')->default(8); // seconds per image
            $table->boolean('loop')->default(true);                       // start again after the last image?
            $table->timestamps();
        });

        Schema::create('media_group_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_group_id')->constrained('media_groups')->cascadeOnDelete();
            $table->foreignId('media_file_id')->constrained('media_files')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_group_items');
        Schema::dropIfExists('media_groups');
    }
};