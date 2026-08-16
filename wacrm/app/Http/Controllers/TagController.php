<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTagRequest;
use App\Http\Requests\UpdateTagRequest;
use App\Http\Resources\TagResource;
use App\Models\Contact;
use App\Models\Tag;
use App\Services\TagService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TagController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Tag::class);

        return TagResource::collection(Tag::query()->orderBy('name')->get());
    }

    public function store(StoreTagRequest $request): TagResource
    {
        $this->authorize('create', Tag::class);

        return new TagResource($this->account($request)->tags()->create($request->validated()));
    }

    public function update(UpdateTagRequest $request, Tag $tag): TagResource
    {
        $this->authorize('update', $tag);

        $tag->fill($request->validated())->save();

        return new TagResource($tag);
    }

    public function destroy(Tag $tag): JsonResponse
    {
        $this->authorize('delete', $tag);

        $tag->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function attach(Request $request, Contact $contact, TagService $tags): JsonResponse
    {
        $this->authorize('update', $contact);

        $validated = $request->validate([
            'tag_ids' => ['required', 'array'],
            'tag_ids.*' => ['required', 'string', 'uuid', 'exists:tags,id'],
        ]);

        foreach ($validated['tag_ids'] as $tagId) {
            $tag = Tag::query()->whereKey($tagId)->first();

            if ($tag !== null && $tag->account_id === $contact->account_id) {
                $tags->attach($contact, $tag);
            }
        }

        return response()->json(['data' => TagResource::collection($contact->tags()->get())]);
    }

    public function detach(Contact $contact, Tag $tag, TagService $tags): JsonResponse
    {
        $this->authorize('update', $contact);

        if ($tag->account_id === $contact->account_id) {
            $tags->detach($contact, $tag);
        }

        return response()->json(['data' => TagResource::collection($contact->tags()->get())]);
    }
}
