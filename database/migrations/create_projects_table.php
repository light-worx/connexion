<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('goal')->nullable();
            $table->string('status', 20)->default('planning'); // planning|active|on_hold|completed|cancelled
            $table->foreignId('group_id')->nullable()->constrained('groups')->nullOnDelete();
            $table->date('target_date')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('project_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('individual_id')->constrained('individuals')->cascadeOnDelete();
            $table->unique(['project_id', 'individual_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('projects');
        Schema::dropIfExists('project_leads');
    }
};