<?php

namespace Database\Factories;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use App\Models\Division;

/**
 * @extends Factory<Admin>
 */
class AdminFactory extends Factory
{
    protected $model = Admin::class;
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $nrp = 'c1424' . $this->faker->unique()->numerify('####');
        return [
            'name' => $this->faker->name(),
            'nrp' => $nrp,
            'email' => strtolower($nrp) . '@john.petra.ac.id',
            'division_id' => Division::factory(),
            'remember_token' => Str::random(10),
        ];
    }
}
