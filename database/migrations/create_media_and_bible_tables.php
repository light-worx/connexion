<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_files', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('file');                       // path on the "local" disk
            $table->string('type', 10)->default('image'); // image | video
            $table->string('mime')->nullable();
            $table->string('ext', 10)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->string('hash', 64)->nullable();       // sha256, lets the local app skip files it already has
            $table->boolean('loop')->default(false);
            $table->timestamps();
        });

        Schema::create('bible_versions', function (Blueprint $table) {
            $table->id();
            $table->string('abbreviation', 20)->unique();
            $table->string('name');
            $table->string('language', 50)->nullable();
            $table->string('rights_basis', 20)->default('public_domain'); // public_domain | licensed | permission
            $table->text('copyright_notice')->nullable();
            $table->boolean('rights_confirmed')->default(false);
            $table->unsignedBigInteger('rights_confirmed_by')->nullable();
            $table->timestamp('rights_confirmed_at')->nullable();
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('verse_count')->default(0);
            $table->timestamps();
        });

        Schema::create('bible_verses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bible_version_id')->constrained('bible_versions')->cascadeOnDelete();
            $table->unsignedTinyInteger('book');          // 1 Genesis ... 66 Revelation
            $table->unsignedSmallInteger('chapter');
            $table->unsignedSmallInteger('verse');
            $table->text('text');
            $table->unique(['bible_version_id', 'book', 'chapter', 'verse']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bible_verses');
        Schema::dropIfExists('bible_versions');
        Schema::dropIfExists('media_files');
    }
};