<?php

namespace Database\Factories;

use App\Enums\BroadcastStatus;
use App\Models\Broadcast;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Broadcast>
 */
class BroadcastFactory extends Factory
{
    protected $model = Broadcast::class;

    public function definition(): array
    {
        return [
            'name' => fake()->sentence(3),
            'template_name' => 'template_'.fake()->numberBetween(1000, 9999),
            'template_language' => 'en_US',
            'status' => BroadcastStatus::Draft,
            'total_recipients' => 0,
        ];
    }
}
