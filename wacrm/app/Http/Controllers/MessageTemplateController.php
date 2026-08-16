<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMessageTemplateRequest;
use App\Http\Requests\UpdateMessageTemplateRequest;
use App\Http\Resources\MessageTemplateResource;
use App\Models\MessageTemplate;
use App\Services\WhatsApp\Exceptions\MetaApiException;
use App\Services\WhatsApp\TemplateSubmissionService;
use App\Services\WhatsApp\TemplateValidatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class MessageTemplateController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return MessageTemplateResource::collection(
            MessageTemplate::query()->orderByDesc('created_at')->get()
        );
    }

    public function show(MessageTemplate $template): MessageTemplateResource
    {
        return new MessageTemplateResource($template);
    }

    public function store(StoreMessageTemplateRequest $request): MessageTemplateResource
    {
        $this->validatePayload($request->validated());

        $template = $this->account($request)->messageTemplates()->create($request->validated());

        return new MessageTemplateResource($template);
    }

    public function update(UpdateMessageTemplateRequest $request, MessageTemplate $template): MessageTemplateResource
    {
        $this->validatePayload(array_merge($request->validated(), ['name' => $template->name]));

        $template->fill($request->validated())->save();

        return new MessageTemplateResource($template);
    }

    public function destroy(MessageTemplate $template): JsonResponse
    {
        $template->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function submit(Request $request, MessageTemplate $template, TemplateSubmissionService $submission): JsonResponse
    {
        $account = $this->account($request);

        $config = $account->whatsappConfig()->first();

        if ($config === null) {
            return response()->json(['error' => 'WhatsApp not configured.'], 400);
        }

        $this->validatePayload($template->toPayloadArray());

        try {
            $submission->submit($config, $template);
        } catch (MetaApiException $e) {
            $template->forceFill(['submission_error' => $e->getMessage()])->save();

            return response()->json(['error' => $e->getMessage()], 400);
        }

        return response()->json(['data' => new MessageTemplateResource($template->refresh())]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function validatePayload(array $payload): void
    {
        try {
            TemplateValidatorService::validateTemplatePayload($payload);
        } catch (InvalidArgumentException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }
}
