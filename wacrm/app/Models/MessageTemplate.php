<?php

namespace App\Models;

use App\Enums\MessageTemplateStatus;
use App\Enums\TemplateCategory;
use App\Enums\TemplateHeaderType;
use Database\Factories\MessageTemplateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class MessageTemplate extends Model
{
    /** @use HasFactory<MessageTemplateFactory> */
    use BelongsToTenant, HasFactory;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $attributes = [
        'status' => 'DRAFT',
    ];

    protected $fillable = [
        'account_id',
        'name',
        'category',
        'language',
        'header_type',
        'header_content',
        'header_handle',
        'header_media_url',
        'body_text',
        'footer_text',
        'buttons',
        'sample_values',
        'status',
        'meta_template_id',
        'rejection_reason',
        'quality_score',
        'submission_error',
        'last_submitted_at',
    ];

    protected $casts = [
        'category' => TemplateCategory::class,
        'header_type' => TemplateHeaderType::class,
        'buttons' => 'array',
        'sample_values' => 'array',
        'status' => MessageTemplateStatus::class,
        'last_submitted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (MessageTemplate $template) {
            if (! $template->getKey()) {
                $template->setAttribute($template->getKeyName(), (string) Str::orderedUuid());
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
     * @return array<string, mixed>
     */
    public function toPayloadArray(): array
    {
        return [
            'name' => $this->name,
            'category' => $this->category->value,
            'language' => $this->language,
            'header_type' => $this->header_type?->value,
            'header_content' => $this->header_content,
            'header_handle' => $this->header_handle,
            'header_media_url' => $this->header_media_url,
            'body_text' => $this->body_text,
            'footer_text' => $this->footer_text,
            'buttons' => $this->buttons,
            'sample_values' => $this->sample_values,
        ];
    }
}
