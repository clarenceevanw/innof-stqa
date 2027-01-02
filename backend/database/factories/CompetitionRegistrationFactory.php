<?php

namespace Database\Factories;

use App\Enum\CompetitionCategory;
use App\Enum\RegionType;
use App\Enum\StatusRegistration;
use App\Models\Competition;
use App\Models\CompetitionRegistration;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitionRegistration>
 */
class CompetitionRegistrationFactory extends Factory
{
    protected $model = CompetitionRegistration::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'competition_id' => Competition::factory(),
            'verified_by' => null,
            'draft_data' => null,
            'group_name' => null,
            'region' => RegionType::NATIONAL->value,
            'category' => CompetitionCategory::INTERMEDIATE->value,
            'status' => StatusRegistration::VERIFIED->value,
            'rejection_reason' => null,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StatusRegistration::DRAFT->value,
            'draft_data' => [],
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

    public function rejected(string $reason = 'Invalid data'): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StatusRegistration::REJECTED->value,
            'rejection_reason' => $reason,
        ]);
    }
}
