<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Services\WhatsApp\ConversationResolverService;
use App\Services\WhatsApp\Exceptions\SendMessageException;
use App\Services\WhatsApp\SendMessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WhatsAppSendController extends Controller
{
    public function store(Request $request, SendMessageService $send, ConversationResolverService $resolver): JsonResponse
    {
        $account = $this->account($request);

        $conversationId = $request->input('conversation_id');
        $contactId = $request->input('contact_id');
        $messageType = (string) $request->input('message_type', '');

        if (($conversationId === null && $contactId === null) || $messageType === '') {
            return response()->json(['error' => 'Either conversation_id or contact_id, plus message_type, are required.'], 400);
        }

        $params = [
            'message_type' => $messageType,
            'content_text' => $request->input('content_text'),
            'media_url' => $request->input('media_url'),
            'filename' => $request->input('filename'),
            'template_name' => $request->input('template_name'),
            'template_language' => $request->input('template_language'),
            'template_params' => $request->input('template_params', []),
            'interactive_payload' => $request->input('interactive_payload'),
            'reply_to_message_id' => $request->input('reply_to_message_id'),
        ];

        try {
            $send->validateParams($messageType, $params['content_text'], $params['media_url'], $params['template_name'], $params['interactive_payload']);
        } catch (SendMessageException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        }

        if ($conversationId !== null) {
            $conversation = Conversation::query()
                ->where('account_id', $account->id)
                ->whereKey($conversationId)
                ->first();

            if ($conversation === null) {
                return response()->json(['error' => 'Conversation not found.'], 404);
            }
        } else {
            $contact = $account->contacts()->whereKey($contactId)->first();

            if ($contact === null) {
                return response()->json(['error' => 'Contact not found.'], 404);
            }

            $conversation = $resolver->resolve($account, $contact->phone, $contact->name)['conversation'];
        }

        try {
            $result = $send->sendToConversation($conversation, $params);
        } catch (SendMessageException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        }

        return response()->json([
            'success' => true,
            'message_id' => $result['message_id'],
            'whatsapp_message_id' => $result['whatsapp_message_id'],
        ]);
    }
}
