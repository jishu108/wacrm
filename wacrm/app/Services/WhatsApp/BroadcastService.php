<?php

namespace App\Services\WhatsApp;

use App\Enums\BroadcastRecipientStatus;
use App\Enums\BroadcastStatus;
use App\Models\Account;
use App\Models\Broadcast;
use App\Models\BroadcastRecipient;
use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Support\PhoneUtils;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Stancl\Tenancy\Database\TenantScope;

class BroadcastService
{
    public const MAX_RECIPIENTS = 1000;

    public function __construct(private readonly MetaApiService $meta) {}

    /**
     * Plan a broadcast: resolve the audience to contacts and persist the
     * broadcast + recipient rows (status 'pending'). Nothing is sent here.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(Account $account, array $input): Broadcast
    {
        $templateName = (string) ($input['template_name'] ?? '');

        if ($templateName === '') {
            throw new InvalidArgumentException("'template_name' is required.");
        }

        $contacts = $this->resolveAudience($account, $input);

        if ($contacts->isEmpty()) {
            throw new InvalidArgumentException('No recipients matched the audience.');
        }

        $templateParams = is_array($input['template_params'] ?? null) ? $input['template_params'] : [];

        return DB::transaction(function () use ($account, $input, $contacts, $templateParams, $templateName) {
            $broadcast = $account->broadcasts()->create([
                'name' => isset($input['name']) && $input['name'] !== '' ? $input['name'] : "Broadcast ({$templateName})",
                'template_name' => $templateName,
                'template_language' => $input['template_language'] ?? 'en_US',
                'template_variables' => $input['template_variables'] ?? null,
                'audience_filter' => $input['audience_filter'] ?? null,
                'scheduled_at' => $input['scheduled_at'] ?? null,
                'status' => BroadcastStatus::Draft,
                'total_recipients' => $contacts->count(),
            ]);

            foreach ($contacts as $contact) {
                $broadcast->recipients()->create([
                    'contact_id' => $contact->id,
                    'status' => BroadcastRecipientStatus::Pending,
                    'template_params' => $templateParams,
                ]);
            }

            return $broadcast;
        });
    }

    /**
     * Fan out a broadcast to its pending recipients. Claimed with a
     * delivery lock so two concurrent passes can't both send.
     */
    public function deliver(Broadcast $broadcast): void
    {
        if (! $this->claimLock($broadcast)) {
            return;
        }

        try {
            $account = $broadcast->account;

            if ($account === null) {
                $this->markAllFailed($broadcast, 'No account linked to this broadcast.');

                return;
            }

            $config = $account->whatsappConfig()->first();

            if ($config === null) {
                $this->markAllFailed($broadcast, 'WhatsApp not configured.');

                return;
            }

            $accessToken = $config->access_token;

            if ($accessToken === null || $accessToken === '') {
                $this->markAllFailed($broadcast, 'WhatsApp access token is missing.');

                return;
            }

            $template = TemplateBodyBuilder::resolveTemplateRow($account, $broadcast->template_name, $broadcast->template_language);

            $recipients = $broadcast->recipients()
                ->where('status', BroadcastRecipientStatus::Pending)
                ->with('contact')
                ->orderBy('created_at')
                ->limit(self::MAX_RECIPIENTS)
                ->get();

            foreach ($recipients as $recipient) {
                $this->deliverRecipient($broadcast, $config->phone_number_id, $accessToken, $template, $recipient);
            }

            $this->recomputeCounts($broadcast);
            $this->finalizeStatus($broadcast);
        } finally {
            $this->releaseLock($broadcast);
        }
    }

    /**
     * @param  array<int, string>  $statuses
     */
    public function resume(Broadcast $broadcast, array $statuses): void
    {
        if (! $this->claimLock($broadcast)) {
            return;
        }

        try {
            $account = $broadcast->account;

            if ($account === null) {
                return;
            }

            $config = $account->whatsappConfig()->first();

            if ($config === null) {
                return;
            }

            $accessToken = $config->access_token;

            if ($accessToken === null || $accessToken === '') {
                return;
            }

            $template = TemplateBodyBuilder::resolveTemplateRow($account, $broadcast->template_name, $broadcast->template_language);

            $recipients = $broadcast->recipients()
                ->whereIn('status', $statuses)
                ->with('contact')
                ->orderBy('created_at')
                ->limit(self::MAX_RECIPIENTS)
                ->get();

            foreach ($recipients as $recipient) {
                $this->deliverRecipient($broadcast, $config->phone_number_id, $accessToken, $template, $recipient);
            }

            $this->recomputeCounts($broadcast);
            $this->finalizeStatus($broadcast);
        } finally {
            $this->releaseLock($broadcast);
        }
    }

    /**
     * Re-derive the aggregate count columns from the recipient rows.
     */
    public function recomputeCounts(Broadcast $broadcast): void
    {
        $counts = $broadcast->recipients()
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $sent = ($counts['sent'] ?? 0) + ($counts['delivered'] ?? 0) + ($counts['read'] ?? 0) + ($counts['replied'] ?? 0);
        $delivered = ($counts['delivered'] ?? 0) + ($counts['read'] ?? 0) + ($counts['replied'] ?? 0);
        $read = ($counts['read'] ?? 0) + ($counts['replied'] ?? 0);

        $broadcast->forceFill([
            'sent_count' => $sent,
            'delivered_count' => $delivered,
            'read_count' => $read,
            'replied_count' => $counts['replied'] ?? 0,
            'failed_count' => $counts['failed'] ?? 0,
        ])->save();
    }

    /**
     * Flip the broadcast out of 'sending' once no recipient is pending.
     */
    public function finalizeStatus(Broadcast $broadcast): void
    {
        if ($broadcast->recipients()->where('status', BroadcastRecipientStatus::Pending)->exists()) {
            return;
        }

        $total = $broadcast->recipients()->count();
        $failed = $broadcast->recipients()->where('status', BroadcastRecipientStatus::Failed)->count();

        $broadcast->forceFill([
            'status' => $failed > 0 && $failed === $total ? BroadcastStatus::Failed : BroadcastStatus::Sent,
        ])->save();
    }

    /**
     * Mirror a Meta status webhook onto the matching recipient and refresh counts.
     */
    public function updateRecipientStatus(string $whatsappMessageId, string $status): void
    {
        $recipient = BroadcastRecipient::query()->where('whatsapp_message_id', $whatsappMessageId)->first();

        if ($recipient === null) {
            return;
        }

        $incoming = BroadcastRecipientStatus::tryFrom($status);

        if ($incoming === null || ! BroadcastRecipientStatus::isValidTransition($recipient->status, $incoming)) {
            return;
        }

        $timestampFields = [
            BroadcastRecipientStatus::Sent->value => 'sent_at',
            BroadcastRecipientStatus::Delivered->value => 'delivered_at',
            BroadcastRecipientStatus::Read->value => 'read_at',
            BroadcastRecipientStatus::Replied->value => 'replied_at',
        ];

        $updates = ['status' => $incoming];

        if (isset($timestampFields[$incoming->value])) {
            $updates[$timestampFields[$incoming->value]] = now();
        }

        $recipient->forceFill($updates)->save();

        $broadcast = Broadcast::query()->withoutGlobalScope(TenantScope::class)->find($recipient->broadcast_id);

        if ($broadcast !== null) {
            $this->recomputeCounts($broadcast);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return Collection<int, Contact>
     */
    private function resolveAudience(Account $account, array $input)
    {
        $contactIds = $input['contact_ids'] ?? null;
        $tagId = $input['tag_id'] ?? null;

        if (is_array($contactIds) && $contactIds !== []) {
            return $account->contacts()->whereKey($contactIds)->get();
        }

        if ($tagId !== null) {
            return $account->contacts()
                ->whereHas('tags', fn ($q) => $q->where('tags.id', $tagId))
                ->get();
        }

        throw new InvalidArgumentException('Provide contact_ids or tag_id.');
    }

    private function claimLock(Broadcast $broadcast): bool
    {
        $updated = Broadcast::query()
            ->whereKey($broadcast->id)
            ->where('account_id', $broadcast->account_id)
            ->where(function ($q) {
                $q->whereNull('delivery_locked_at')
                    ->orWhere('delivery_locked_at', '<', now()->subMinutes(30));
            })
            ->update([
                'delivery_locked_at' => now(),
                'status' => BroadcastStatus::Sending,
            ]);

        return $updated > 0;
    }

    private function releaseLock(Broadcast $broadcast): void
    {
        Broadcast::query()
            ->whereKey($broadcast->id)
            ->update(['delivery_locked_at' => null]);
    }

    private function markAllFailed(Broadcast $broadcast, string $message): void
    {
        $broadcast->recipients()
            ->where('status', BroadcastRecipientStatus::Pending)
            ->update([
                'status' => BroadcastRecipientStatus::Failed,
                'error_message' => $message,
            ]);

        $this->recomputeCounts($broadcast);
        $this->finalizeStatus($broadcast);
    }

    private function deliverRecipient(Broadcast $broadcast, string $phoneNumberId, string $accessToken, ?MessageTemplate $template, BroadcastRecipient $recipient): void
    {
        $phone = $recipient->contact?->phone;

        if ($phone === null || $phone === '' || ! PhoneUtils::isValidE164(PhoneUtils::normalize($phone))) {
            $recipient->forceFill([
                'status' => BroadcastRecipientStatus::Failed,
                'error_message' => 'No valid phone number on contact',
            ])->save();

            return;
        }

        $params = is_array($recipient->template_params) ? $recipient->template_params : [];
        $components = $template !== null ? TemplateSendBuilder::buildSendComponents($template, ['body' => $params]) : null;

        foreach (PhoneUtils::phoneVariants(PhoneUtils::normalize($phone)) as $variant) {
            try {
                $result = $this->meta->sendTemplateMessage(
                    $phoneNumberId,
                    $accessToken,
                    $variant,
                    $broadcast->template_name,
                    $params,
                    $broadcast->template_language,
                    null,
                    $components,
                );

                $recipient->forceFill([
                    'status' => BroadcastRecipientStatus::Sent,
                    'sent_at' => now(),
                    'whatsapp_message_id' => $result['messageId'],
                    'error_message' => null,
                ])->save();

                return;
            } catch (\Throwable $e) {
                if (! PhoneUtils::isRecipientNotAllowedError($e->getMessage())) {
                    $recipient->forceFill([
                        'status' => BroadcastRecipientStatus::Failed,
                        'error_message' => $e->getMessage(),
                    ])->save();

                    return;
                }
            }
        }

        $recipient->forceFill([
            'status' => BroadcastRecipientStatus::Failed,
            'error_message' => 'Meta rejected every phone variant.',
        ])->save();
    }
}
