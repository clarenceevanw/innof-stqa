<?php

use App\Enum\StatusRegistration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('event_registrations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignUuid('verified_by')->nullable()->constrained('admins')->nullOnDelete();

            $table->json('draft_data')->nullable();
            $table->string('payment_proof')->nullable();

            $table->string('status', 50)->default(StatusRegistration::DRAFT->value);
            $table->text('rejection_reason')->nullable();

            $table->unique(['user_id', 'event_id']);
            $table->index(['event_id', 'status']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('event_registrations');
    }
};
