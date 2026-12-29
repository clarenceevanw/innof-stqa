<?php

use App\Enum\AttendedStatus;
use App\Enum\TicketCategory;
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
        Schema::create('event_tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('ticket_code')->unique();
            $table->foreignUuid('event_registration_id')->constrained('event_registrations')->cascadeOnDelete();
            $table->string('guest_name')->nullable();
            $table->string('ticket_category', 50)->default(TicketCategory::GUEST->value);

            $table->string('attended_status', 50)->default(AttendedStatus::PENDING->value);
            $table->timestamp('check_in_at')->nullable();
            $table->timestamp('check_out_at')->nullable();

            $table->index('event_registration_id');
            $table->index('attended_status');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('event_tickets');
    }
};
