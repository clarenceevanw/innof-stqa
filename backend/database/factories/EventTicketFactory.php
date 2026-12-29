<?php

namespace Database\Factories;

use App\Enum\AttendedStatus;
use App\Enum\TicketCategory;
use App\Models\EventRegistration;
use App\Models\EventTicket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\EventTicket>
 */
class EventTicketFactory extends Factory
{
    protected $model = EventTicket::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ticket_code' => 'TIX-'.strtoupper(fake()->unique()->bothify('??##??##')),
            'event_registration_id' => EventRegistration::factory(),
            'guest_name' => fake()->name(),
            'ticket_category' => TicketCategory::GUEST->value,
            'attended_status' => AttendedStatus::PENDING->value,
            'check_in_at' => null,
            'check_out_at' => null,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'attended_status' => AttendedStatus::PENDING->value,
            'check_in_at' => null,
            'check_out_at' => null,
        ]);
    }

    public function checkedIn(): static
    {
        return $this->state(fn (array $attributes) => [
            'attended_status' => AttendedStatus::CHECKED_IN->value,
            'check_in_at' => now(),
            'check_out_at' => null,
        ]);
    }

    public function checkedOut(): static
    {
        return $this->state(fn (array $attributes) => [
            'attended_status' => AttendedStatus::CHECKED_OUT->value,
            'check_in_at' => now()->subHour(),
            'check_out_at' => now(),
        ]);
    }

    public function category(TicketCategory $category): static
    {
        return $this->state(fn (array $attributes) => [
            'ticket_category' => $category->value,
        ]);
    }

    public function guest(): static
    {
        return $this->category(TicketCategory::GUEST);
    }

    public function dft22(): static
    {
        return $this->category(TicketCategory::DFT22);
    }

    public function competitionParticipant(): static
    {
        return $this->category(TicketCategory::COMPETITION_PARTICIPANT);
    }
}
