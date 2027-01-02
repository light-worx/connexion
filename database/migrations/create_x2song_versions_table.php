<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('song_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('song_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);                  // e.g. "Evening band"
            $table->string('verseorder', 191)->nullable(); // null = same as the song
            $table->text('lyrics')->nullable();            // null = same as the song
            $table->timestamps();
        });

        Schema::table('setitems', function (Blueprint $table) {
            $table->foreignId('song_version_id')->nullable()->constrained('song_versions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('setitems', fn (Blueprint $table) => $table->dropConstrainedForeignId('song_version_id'));
        Schema::dropIfExists('song_versions');
    }
};