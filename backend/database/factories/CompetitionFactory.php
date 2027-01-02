<?php

namespace Database\Factories;

use App\Enum\ParticipantType;
use App\Models\Competition;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Competition>
 */
class CompetitionFactory extends Factory
{
    protected $model = Competition::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'name' => ucfirst($name),
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'participant_type' => ParticipantType::INDIVIDUAL->value,
            'min_members' => 1,
            'max_members' => 1,
            'wa_link_international' => 'https://chat.whatsapp.com/'.Str::random(12),
            'wa_link_national' => 'https://chat.whatsapp.com/'.Str::random(12),
            'description' => fake()->paragraph(),
            'is_active' => true,
            'registration_open_at' => now()->subDay(),
            'registration_close_at' => now()->addDays(7),
            'submission_open_at' => now()->addDay(),
            'submission_close_at' => now()->addDays(14),
        ];
    }

    public function individual(): static
    {
        return $this->state(fn (array $attributes) => [
            'participant_type' => ParticipantType::INDIVIDUAL->value,
            'min_members' => 1,
            'max_members' => 1,
        ]);
    }

    public function group(int $min = 2, int $max = 3): static
    {
        return $this->state(fn (array $attributes) => [
            'participant_type' => ParticipantType::GROUP->value,
            'min_members' => $min,
            'max_members' => $max,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
