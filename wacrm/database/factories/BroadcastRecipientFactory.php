<?php

namespace Database\Factories;

use App\Enums\BroadcastRecipientStatus;
use App\Models\BroadcastRecipient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BroadcastRecipient>
 */
class BroadcastRecipientFactory extends Factory
{
    protected $model = BroadcastRecipient::class;

    public function definition(): array
    {
        return [
            'status' => BroadcastRecipientStatus::Pending,
        ];
    }
}
