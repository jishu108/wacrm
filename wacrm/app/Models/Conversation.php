<?php

namespace App\Models;

use App\Enums\ConversationStatus;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use BelongsToTenant, HasFactory;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'account_id',
        'contact_id',
        'status',
        'assigned_agent_id',
        'last_message_text',
        'last_message_at',
        'unread_count',
    ];

    protected $casts = [
        'status' => ConversationStatus::class,
        'last_message_at' => 'datetime',
        'unread_count' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (Conversation $conversation) {
            if (! $conversation->getKey()) {
                $conversation->setAttribute($conversation->getKeyName(), (string) Str::orderedUuid());
            }
        });
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_agent_id');
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id');
    }

    /**
     * @return HasMany<MessageReaction, $this>
     */
    public function reactions(): HasMany
    {
        return $this->hasMany(MessageReaction::class, 'conversation_id');
    }

    /**
     * Atomically bump the unread count and refresh the last-message summary.
     */
    public function bumpOnInbound(string $lastMessageText): void
    {
        $this->forceFill([
            'unread_count' => $this->unread_count + 1,
            'last_message_text' => $lastMessageText,
            'last_message_at' => now(),
        ])->save();
    }

    public function reopen(): void
    {
        if ($this->status === ConversationStatus::Closed) {
            $this->forceFill(['status' => ConversationStatus::Open])->save();
        }
    }
}
