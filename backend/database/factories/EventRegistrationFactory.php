<?php

namespace Database\Factories;

use App\Enum\EventCategory;
use App\Enum\StatusRegistration;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\EventRegistration>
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
            'event_id' => function () {
                $title = fake()->unique()->sentence(3);

                return Event::create([
                    'title' => $title,
                    'slug' => Str::slug($title).'-'.Str::lower(Str::random(6)),
                    'category' => EventCategory::TALKSHOW->value,
                    'description' => fake()->paragraph(),
                    'price' => 0,
                    'quota' => 100,
                    'max_tickets_per_user' => 1,
                    'venue' => fake()->city(),
                    'wa_link' => 'https://chat.whatsapp.com/'.Str::random(12),
                    'start_time' => now()->addDays(7),
                    'close_registration_at' => now()->addDays(6),
                    'is_active' => true,
                ])->id;
            },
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
