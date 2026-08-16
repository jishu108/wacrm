<?php

namespace App\Models;

use App\Enums\WhatsAppConfigStatus;
use Database\Factories\WhatsAppConfigFactory;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class WhatsAppConfig extends Model
{
    /** @use HasFactory<WhatsAppConfigFactory> */
    use BelongsToTenant, HasFactory;

    protected $table = 'whatsapp_configs';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'account_id',
        'phone_number_id',
        'waba_id',
        'access_token',
        'verify_token',
        'status',
        'connected_at',
        'registered_at',
        'subscribed_apps_at',
        'last_registration_error',
        'mirror_inbound_media',
    ];

    protected $casts = [
        'status' => WhatsAppConfigStatus::class,
        'connected_at' => 'datetime',
        'registered_at' => 'datetime',
        'subscribed_apps_at' => 'datetime',
        'mirror_inbound_media' => 'bool',
    ];

    protected $hidden = [
        'access_token',
        'verify_token',
    ];

    protected static function booted(): void
    {
        static::creating(function (WhatsAppConfig $config) {
            if (! $config->getKey()) {
                $config->setAttribute($config->getKeyName(), (string) Str::orderedUuid());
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

    public function setAccessTokenAttribute(?string $value): void
    {
        $this->attributes['access_token'] = $value !== null && $value !== ''
            ? Crypt::encryptString($value)
            : $value;
    }

    /**
     * @throws DecryptException
     */
    public function decryptAccessToken(): ?string
    {
        $value = $this->getRawOriginal('access_token');

        if ($value === null || $value === '') {
            return null;
        }

        return Crypt::decryptString($value);
    }

    /**
     * @throws DecryptException
     */
    public function getAccessTokenAttribute(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Crypt::decryptString($value);
    }

    public function setVerifyTokenAttribute(?string $value): void
    {
        $this->attributes['verify_token'] = $value !== null && $value !== ''
            ? Crypt::encryptString($value)
            : $value;
    }

    /**
     * @throws DecryptException
     */
    public function getVerifyTokenAttribute(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Crypt::decryptString($value);
    }
}
