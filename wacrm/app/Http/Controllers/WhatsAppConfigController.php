<?php

namespace App\Http\Controllers;

use App\Enums\WhatsAppConfigStatus;
use App\Models\WhatsAppConfig;
use App\Services\WhatsApp\Exceptions\MetaApiException;
use App\Services\WhatsApp\MetaApiService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class WhatsAppConfigController extends Controller
{
    public function show(Request $request, MetaApiService $meta): JsonResponse
    {
        $config = $this->account($request)->whatsappConfig()->first();

        if ($config === null) {
            return response()->json([
                'connected' => false,
                'reason' => 'no_config',
                'message' => 'No WhatsApp configuration saved yet.',
            ]);
        }

        try {
            $accessToken = $config->decryptAccessToken();
        } catch (DecryptException) {
            return response()->json([
                'connected' => false,
                'reason' => 'token_corrupted',
                'needs_reset' => true,
                'message' => 'The stored access token cannot be decrypted. Reset and re-save.',
            ]);
        }

        if ($accessToken === null) {
            return response()->json(['connected' => false, 'reason' => 'no_config', 'message' => 'No access token saved.']);
        }

        try {
            $phoneInfo = $meta->verifyPhoneNumber($config->phone_number_id, $accessToken);

            return response()->json(['connected' => true, 'phone_info' => $phoneInfo]);
        } catch (MetaApiException $e) {
            return response()->json([
                'connected' => false,
                'reason' => 'meta_api_error',
                'message' => "Meta API rejected the credentials: {$e->getMessage()}",
            ]);
        }
    }

    public function store(Request $request, MetaApiService $meta): JsonResponse
    {
        $validated = $request->validate([
            'phone_number_id' => ['required', 'string'],
            'waba_id' => ['nullable', 'string'],
            'access_token' => ['required', 'string'],
            'verify_token' => ['nullable', 'string'],
            'pin' => ['nullable', 'string', 'regex:/^\d{6}$/'],
        ]);

        $account = $this->account($request);

        $claimed = WhatsAppConfig::query()
            ->where('phone_number_id', $validated['phone_number_id'])
            ->where('account_id', '!=', $account->id)
            ->exists();

        if ($claimed) {
            throw ValidationException::withMessages([
                'phone_number_id' => 'This WhatsApp phone number is already linked to another account.',
            ]);
        }

        try {
            $phoneInfo = $meta->verifyPhoneNumber($validated['phone_number_id'], $validated['access_token']);
        } catch (MetaApiException $e) {
            throw ValidationException::withMessages([
                'access_token' => "Meta API error: {$e->getMessage()}",
            ]);
        }

        $existing = $account->whatsappConfig()->first();

        $sameNumber = $existing !== null
            && $existing->phone_number_id === $validated['phone_number_id']
            && $existing->registered_at !== null;

        $needsRegistration = ! $sameNumber || ($validated['pin'] ?? null) !== null;

        $registeredAt = $existing?->registered_at;
        $registrationError = null;

        if ($needsRegistration && ($validated['pin'] ?? null) !== null) {
            try {
                $meta->registerPhoneNumber($validated['phone_number_id'], $validated['access_token'], $validated['pin']);
                $registeredAt = now();
            } catch (MetaApiException $e) {
                $registrationError = $e->getMessage();
            }
        }

        $subscribedAppsAt = null;

        if (($validated['waba_id'] ?? null) !== null) {
            try {
                $meta->subscribeWabaToApp($validated['waba_id'], $validated['access_token']);
                $subscribedAppsAt = now();
            } catch (MetaApiException) {
                // Non-fatal — the diagnostic endpoint surfaces this state.
            }
        }

        $config = $existing ?? new WhatsAppConfig;

        $config->forceFill([
            'account_id' => $account->id,
            'phone_number_id' => $validated['phone_number_id'],
            'waba_id' => $validated['waba_id'] ?? null,
            'access_token' => $validated['access_token'],
            'verify_token' => $validated['verify_token'] ?? null,
            'status' => $registrationError !== null ? WhatsAppConfigStatus::Disconnected : WhatsAppConfigStatus::Connected,
            'connected_at' => $registrationError !== null ? null : now(),
            'registered_at' => $registrationError !== null ? null : $registeredAt,
            'subscribed_apps_at' => $subscribedAppsAt,
            'last_registration_error' => $registrationError,
        ])->save();

        return response()->json([
            'success' => $registrationError === null,
            'saved' => true,
            'registered' => $config->registered_at !== null,
            'registration_error' => $registrationError,
            'phone_info' => $phoneInfo,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->account($request)->whatsappConfig()->delete();

        return response()->json(['success' => true]);
    }
}
