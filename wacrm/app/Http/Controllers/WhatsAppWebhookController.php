<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWebhookJob;
use App\Models\WhatsAppConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        // Symfony's Request normalises query keys the same way parse_str()
        // does: Meta's `hub.mode` / `hub.verify_token` / `hub.challenge`
        // arrive as underscores.
        $mode = $request->query('hub_mode');
        $challenge = $request->query('hub_challenge');
        $verifyToken = $request->query('hub_verify_token');

        if ($mode !== 'subscribe' || $challenge === null || $verifyToken === null) {
            return response('Missing verification parameters', 400);
        }

        // Accept the operator-configured token so Meta's callback can be
        // verified even before any account has saved a WhatsApp config.
        $envToken = config('services.meta.verify_token');

        if (is_string($envToken) && $envToken !== '' && hash_equals($envToken, (string) $verifyToken)) {
            return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
        }

        $configs = WhatsAppConfig::query()->get(['id', 'verify_token']);

        foreach ($configs as $config) {
            try {
                if ($config->verify_token !== null && hash_equals((string) $config->verify_token, (string) $verifyToken)) {
                    return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
                }
            } catch (\Throwable) {
                // Malformed token row — skip and keep checking.
            }
        }

        return response('Verification token mismatch', 403);
    }

    public function handle(Request $request): JsonResponse
    {
        $body = json_decode($request->getContent(), true);

        if (! is_array($body)) {
            return response()->json(['error' => 'Invalid JSON.'], 400);
        }

        ProcessWebhookJob::dispatch($body);

        return response()->json(['status' => 'received']);
    }
}
