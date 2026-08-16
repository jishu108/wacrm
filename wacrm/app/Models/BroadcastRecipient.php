<?php

namespace App\Models;

use App\Enums\BroadcastRecipientStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class BroadcastRecipient extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'broadcast_id',
        'contact_id',
        'status',
        'sent_at',
        'delivered_at',
        'read_at',
        'replied_at',
        'error_message',
        'whatsapp_message_id',
        'template_params',
    ];

    protected $casts = [
        'status' => BroadcastRecipientStatus::class,
        'template_params' => 'array',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'read_at' => 'datetime',
        'replied_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (BroadcastRecipient $recipient) {
            if (! $recipient->getKey()) {
                $recipient->setAttribute($recipient->getKeyName(), (string) Str::orderedUuid());
            }
        });
    }

    /**
     * @return BelongsTo<Broadcast, $this>
     */
    public function broadcast(): BelongsTo
    {
        return $this->belongsTo(Broadcast::class, 'broadcast_id');
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }
}
