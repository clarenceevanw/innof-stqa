<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\EventTicketRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EventTicketRule>
 */
class EventTicketRuleFactory extends Factory
{
    protected $model = EventTicketRule::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'condition_type' => 'competition',
            'condition_value' => 'restyling',
            'max_tickets' => 4,
        ];
    }
}
