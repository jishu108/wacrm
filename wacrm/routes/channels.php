<?php

use App\Models\Conversation;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

Broadcast::channel('account.{accountId}', function ($user, $accountId) {
    return (string) $user->account_id === (string) $accountId;
});

Broadcast::channel('conversation.{conversationId}', function ($user, $conversationId) {
    return Conversation::query()
        ->where('account_id', $user->account_id)
        ->whereKey($conversationId)
        ->exists();
});
