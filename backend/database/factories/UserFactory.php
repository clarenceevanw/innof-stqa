<?php

namespace Database\Factories;

use App\Enum\UserType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'type' => UserType::EXTERNAL->value,
            'nrp' => null,
            'batch' => null,
            'major' => 'Fashion Design',
            'institution' => fake()->company(),
            'ktm_path' => null,
            'id_card_path' => 'uploads/documents/id_card/sample.jpg',
            'phone' => '+628'.fake()->unique()->numerify('#########'),
            'line' => 'line.'.fake()->unique()->numerify('######'),
            'is_profile_complete' => true,
            'draft_data' => null,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the user is an internal Petra Christian University student.
     */
    public function internal(): static
    {
        return $this->state(function (array $attributes) {
            $nrp = $attributes['nrp'] ?? 'C142'.fake()->unique()->numerify('#####');

            return [
                'type' => UserType::INTERNAL->value,
                'nrp' => $nrp,
                'email' => strtolower($nrp).'@john.petra.ac.id',
                'batch' => 2024,
                'major' => 'Informatics',
                'institution' => 'Petra Christian University',
                'ktm_path' => 'uploads/documents/ktm/sample.jpg',
                'id_card_path' => null,
                'is_profile_complete' => true,
            ];
        });
    }

    /**
     * Indicate that the user is an external participant.
     */
    public function external(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => UserType::EXTERNAL->value,
            'nrp' => null,
            'batch' => null,
            'major' => 'Fashion Design',
            'institution' => fake()->company(),
            'ktm_path' => null,
            'id_card_path' => 'uploads/documents/id_card/sample.jpg',
            'is_profile_complete' => true,
        ]);
    }

    /**
     * Indicate that the user is a general guest.
     */
    public function guest(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => UserType::GUEST->value,
            'nrp' => null,
            'batch' => null,
            'major' => null,
            'institution' => null,
            'ktm_path' => null,
            'id_card_path' => null,
            'is_profile_complete' => true,
        ]);
    }

    /**
     * Indicate that the user has not completed their profile yet.
     */
    public function incomplete(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => UserType::EXTERNAL->value,
            'nrp' => null,
            'batch' => null,
            'major' => null,
            'institution' => null,
            'ktm_path' => null,
            'id_card_path' => null,
            'phone' => null,
            'line' => null,
            'is_profile_complete' => false,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
