<?php

namespace Database\Factories;

use App\Enum\EventCategory;
use App\Models\Event;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    protected $model = Event::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->unique()->words(3, true);

        return [
            'title' => ucfirst($title),
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(6)),
            'category' => EventCategory::TALKSHOW->value,
            'description' => fake()->paragraph(),
            'price' => 0,
            'quota' => 100,
            'max_tickets_per_user' => 1,
            'venue' => fake()->city(),
            'wa_link' => 'https://chat.whatsapp.com/'.Str::random(12),
            'bank_name' => null,
            'bank_account_name' => null,
            'bank_account_number' => null,
            'transfer_note_format' => null,
            'start_time' => now()->addDays(7),
            'close_registration_at' => now()->addDays(6),
            'is_active' => true,
        ];
    }

    public function paid(int $price = 50000): static
    {
        return $this->state(fn (array $attributes) => [
            'price' => $price,
            'bank_name' => 'BCA',
            'bank_account_name' => 'Innofashion 8',
            'bank_account_number' => '1234567890',
            'transfer_note_format' => 'INNOF8-EVENT-NAME',
        ]);
    }

    public function free(): static
    {
        return $this->state(fn (array $attributes) => [
            'price' => 0,
            'bank_name' => null,
            'bank_account_name' => null,
            'bank_account_number' => null,
            'transfer_note_format' => null,
        ]);
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes) => [
            'close_registration_at' => now()->subHour(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function unlimitedQuota(): static
    {
        return $this->state(fn (array $attributes) => [
            'quota' => 0,
        ]);
    }

    public function category(EventCategory $category): static
    {
        return $this->state(fn (array $attributes) => [
            'category' => $category->value,
        ]);
    }
}
