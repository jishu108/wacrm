<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBroadcastRequest;
use App\Http\Resources\BroadcastResource;
use App\Jobs\BroadcastDeliveryJob;
use App\Jobs\BroadcastResumeJob;
use App\Models\Broadcast;
use App\Services\WhatsApp\BroadcastService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class BroadcastController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return BroadcastResource::collection(
            Broadcast::query()->orderByDesc('created_at')->paginate(25)
        );
    }

    public function show(Broadcast $broadcast): BroadcastResource
    {
        return new BroadcastResource($broadcast->load('recipients.contact'));
    }

    public function store(StoreBroadcastRequest $request, BroadcastService $service): BroadcastResource
    {
        try {
            $broadcast = $service->create($this->account($request), $request->validated());
        } catch (InvalidArgumentException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage());
        }

        return new BroadcastResource($broadcast);
    }

    public function send(Broadcast $broadcast): JsonResponse
    {
        BroadcastDeliveryJob::dispatch($broadcast->id);

        return response()->json(['data' => ['status' => 'queued']]);
    }

    public function resume(Request $request, Broadcast $broadcast): JsonResponse
    {
        $scope = (string) $request->input('scope', 'pending');

        $statuses = match ($scope) {
            'failed' => ['failed'],
            'all' => ['pending', 'failed'],
            default => ['pending'],
        };

        BroadcastResumeJob::dispatch($broadcast->id, $statuses);

        return response()->json(['data' => ['status' => 'queued']]);
    }

    public function destroy(Broadcast $broadcast): JsonResponse
    {
        $broadcast->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}
