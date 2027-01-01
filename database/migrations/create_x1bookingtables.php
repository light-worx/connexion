<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('terms_version', 20)->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
        });

        Schema::create('booking_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('venue_id')->constrained('venues')->restrictOnDelete();
            $table->time('start_time');
            $table->time('end_time');
            $table->string('frequency', 20)->default('once'); // once|weekly|fortnightly|monthly
            $table->string('purpose', 191);
            $table->unsignedSmallInteger('attendees')->nullable();
            $table->json('requirements')->nullable();
            $table->string('status', 20)->default('pending'); // pending|approved|declined|cancelled
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('decline_reason')->nullable();
            $table->timestamps();
            $table->index(['venue_id', 'status']);
        });

        Schema::create('booking_request_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_request_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('status', 20)->default('pending');
            $table->foreignId('diaryentry_id')->nullable()->constrained('diaryentries')->nullOnDelete();
            $table->index(['date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_request_dates');
        Schema::dropIfExists('booking_requests');
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn(['terms_version', 'terms_accepted_at']));
    }
};