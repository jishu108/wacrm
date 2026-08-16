<?php

namespace App\Models;

use App\Enums\BroadcastStatus;
use Database\Factories\BroadcastFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class Broadcast extends Model
{
    /** @use HasFactory<BroadcastFactory> */
    use BelongsToTenant, HasFactory;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'account_id',
        'name',
        'template_name',
        'template_language',
        'template_variables',
        'audience_filter',
        'scheduled_at',
        'status',
        'total_recipients',
        'sent_count',
        'delivered_count',
        'read_count',
        'replied_count',
        'failed_count',
        'delivery_locked_at',
    ];

    protected $casts = [
        'status' => BroadcastStatus::class,
        'template_variables' => 'array',
        'audience_filter' => 'array',
        'scheduled_at' => 'datetime',
        'delivery_locked_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Broadcast $broadcast) {
            if (! $broadcast->getKey()) {
                $broadcast->setAttribute($broadcast->getKeyName(), (string) Str::orderedUuid());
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
     * @return HasMany<BroadcastRecipient, $this>
     */
    public function recipients(): HasMany
    {
        return $this->hasMany(BroadcastRecipient::class, 'broadcast_id');
    }
}
