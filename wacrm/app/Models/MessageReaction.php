<?php

namespace App\Models;

use App\Enums\ReactionActor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class MessageReaction extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'message_id',
        'conversation_id',
        'actor_type',
        'actor_id',
        'emoji',
    ];

    protected $casts = [
        'actor_type' => ReactionActor::class,
    ];

    protected static function booted(): void
    {
        static::creating(function (MessageReaction $reaction) {
            if (! $reaction->getKey()) {
                $reaction->setAttribute($reaction->getKeyName(), (string) Str::orderedUuid());
            }
        });
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }
}
