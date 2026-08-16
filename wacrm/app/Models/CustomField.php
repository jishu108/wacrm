<?php

namespace App\Models;

use Database\Factories\CustomFieldFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class CustomField extends Model
{
    /** @use HasFactory<CustomFieldFactory> */
    use BelongsToTenant, HasFactory;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'field_name',
        'field_type',
        'field_options',
        'account_id',
    ];

    protected $casts = [
        'field_options' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (CustomField $field) {
            if (! $field->getKey()) {
                $field->setAttribute($field->getKeyName(), (string) Str::orderedUuid());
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
     * @return HasMany<ContactCustomValue, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(ContactCustomValue::class, 'custom_field_id');
    }
}
