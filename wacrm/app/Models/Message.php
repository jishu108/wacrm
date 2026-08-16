<?php

namespace App\Models;

use App\Enums\MessageContentType;
use App\Enums\MessageStatus;
use App\Enums\SenderType;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'conversation_id',
        'sender_type',
        'sender_id',
        'content_type',
        'content_text',
        'media_url',
        'media_type',
        'template_name',
        'message_id',
        'status',
        'reply_to_message_id',
        'interactive_reply_id',
        'interactive_payload',
        'ai_generated',
    ];

    protected $casts = [
        'sender_type' => SenderType::class,
        'content_type' => MessageContentType::class,
        'status' => MessageStatus::class,
        'interactive_payload' => 'array',
        'ai_generated' => 'bool',
    ];

    protected static function booted(): void
    {
        static::creating(function (Message $message) {
            if (! $message->getKey()) {
                $message->setAttribute($message->getKeyName(), (string) Str::orderedUuid());
            }
        });
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_message_id');
    }

    /**
     * @return HasMany<MessageReaction, $this>
     */
    public function reactions(): HasMany
    {
        return $this->hasMany(MessageReaction::class, 'message_id');
    }
}
