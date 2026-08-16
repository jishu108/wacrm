<?php

namespace Database\Factories;

use App\Enums\MessageTemplateStatus;
use App\Enums\TemplateCategory;
use App\Models\MessageTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MessageTemplate>
 */
class MessageTemplateFactory extends Factory
{
    protected $model = MessageTemplate::class;

    public function definition(): array
    {
        return [
            'name' => 'template_'.fake()->unique()->numberBetween(1000, 999999),
            'category' => TemplateCategory::Utility,
            'language' => 'en_US',
            'body_text' => 'Hello {{1}}',
            'status' => MessageTemplateStatus::Approved,
            'sample_values' => ['body' => ['World']],
        ];
    }
}
