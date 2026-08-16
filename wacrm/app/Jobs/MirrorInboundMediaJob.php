<?php

namespace App\Jobs;

use App\Models\Message;
use App\Services\WhatsApp\MetaApiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Best-effort copy of inbound WhatsApp media into local storage so it
 * outlives Meta's ~30-day retention. On any failure the message keeps
 * its proxy URL and the job simply fails silently.
 */
class MirrorInboundMediaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public readonly Message $message,
        public readonly ?string $accessToken,
        public readonly string $mediaId,
        public readonly ?string $mimeType,
    ) {}

    public function handle(MetaApiService $meta): void
    {
        if ($this->accessToken === null || $this->accessToken === '') {
            return;
        }

        try {
            $info = $meta->getMediaUrl($this->mediaId, $this->accessToken);
        } catch (\Throwable) {
            return;
        }

        try {
            $downloaded = $meta->downloadMedia($info['url'], $this->accessToken);
        } catch (\Throwable) {
            return;
        }

        $extension = $this->extensionForMime($this->mimeType ?? $info['mimeType']);
        $filename = "{$this->mediaId}.{$extension}";

        $accountId = $this->message->conversation?->account_id;

        $path = $accountId !== null
            ? "chat-media/account-{$accountId}/inbound/{$filename}"
            : "chat-media/inbound/{$filename}";

        try {
            Storage::put($path, $downloaded['buffer']);
        } catch (\Throwable) {
            return;
        }

        $this->message->forceFill(['media_url' => $path])->save();
    }

    private function extensionForMime(string $mimeType): string
    {
        $base = Str::before(Str::lower(trim($mimeType)), ';');

        return match ($base) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'video/mp4' => 'mp4',
            'video/3gpp', 'video/3gp' => '3gp',
            'video/quicktime' => 'mov',
            'audio/ogg', 'audio/opus' => 'ogg',
            'audio/mpeg' => 'mp3',
            'audio/aac' => 'aac',
            'audio/mp4' => 'm4a',
            'application/pdf' => 'pdf',
            'text/plain' => 'txt',
            default => 'bin',
        };
    }
}
