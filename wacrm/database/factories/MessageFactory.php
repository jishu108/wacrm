<?php

namespace Database\Factories;

use App\Enums\MessageContentType;
use App\Enums\MessageStatus;
use App\Enums\SenderType;
use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    protected $model = Message::class;

    public function definition(): array
    {
        return [
            'sender_type' => SenderType::Customer,
            'content_type' => MessageContentType::Text,
            'content_text' => fake()->sentence(),
            'status' => MessageStatus::Delivered,
        ];
    }
}
