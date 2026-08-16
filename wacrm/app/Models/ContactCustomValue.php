<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ContactCustomValue extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'contact_id',
        'custom_field_id',
        'value',
    ];

    protected static function booted(): void
    {
        static::creating(function (ContactCustomValue $value) {
            if (! $value->getKey()) {
                $value->setAttribute($value->getKeyName(), (string) Str::orderedUuid());
            }
        });
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /**
     * @return BelongsTo<CustomField, $this>
     */
    public function customField(): BelongsTo
    {
        return $this->belongsTo(CustomField::class, 'custom_field_id');
    }
}
