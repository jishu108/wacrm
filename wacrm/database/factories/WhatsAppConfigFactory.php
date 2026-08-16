<?php

namespace Database\Factories;

use App\Enums\WhatsAppConfigStatus;
use App\Models\WhatsAppConfig;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WhatsAppConfig>
 */
class WhatsAppConfigFactory extends Factory
{
    protected $model = WhatsAppConfig::class;

    public function definition(): array
    {
        return [
            'phone_number_id' => fake()->unique()->numerify('###########'),
            'waba_id' => fake()->numerify('###########'),
            'access_token' => 'test-access-token',
            'status' => WhatsAppConfigStatus::Connected,
            'mirror_inbound_media' => true,
        ];
    }
}
