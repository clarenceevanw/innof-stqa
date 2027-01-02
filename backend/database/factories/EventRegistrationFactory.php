<?php

namespace Database\Factories;

use App\Enum\StatusRegistration;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EventRegistration>
 */
class EventRegistrationFactory extends Factory
{
    protected $model = EventRegistration::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'event_id' => Event::factory(),
            'verified_by' => null,
            'draft_data' => null,
            'payment_proof' => null,
            'status' => StatusRegistration::PENDING->value,
            'rejection_reason' => null,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StatusRegistration::DRAFT->value,
            'draft_data' => ['payment_proof' => null],
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StatusRegistration::PENDING->value,
            'draft_data' => null,
            'rejection_reason' => null,
        ]);
    }

    public function verified(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StatusRegistration::VERIFIED->value,
            'draft_data' => null,
            'rejection_reason' => null,
        ]);
    }

    public function rejected(string $reason = 'Invalid payment proof'): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StatusRegistration::REJECTED->value,
            'rejection_reason' => $reason,
        ]);
    }
}
