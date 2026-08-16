<?php

namespace App\Models;

use App\Support\PhoneUtils;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use BelongsToTenant, HasFactory;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'phone',
        'name',
        'email',
        'company',
        'avatar_url',
        'account_id',
    ];

    protected static function booted(): void
    {
        static::creating(function (Contact $contact) {
            if (! $contact->getKey()) {
                $contact->setAttribute($contact->getKeyName(), (string) Str::orderedUuid());
            }
        });
    }

    /**
     * Keep phone_normalized in lockstep with phone (digits-only).
     */
    public function setPhoneAttribute(?string $value): void
    {
        $this->attributes['phone'] = $value ?? '';
        $this->attributes['phone_normalized'] = PhoneUtils::normalize($value);
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'contact_tags', 'contact_id', 'tag_id');
    }

    /**
     * @return HasMany<ContactCustomValue, $this>
     */
    public function customValues(): HasMany
    {
        return $this->hasMany(ContactCustomValue::class, 'contact_id');
    }

    /**
     * @return HasMany<ContactNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(ContactNote::class, 'contact_id');
    }
}
