<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomFieldRequest;
use App\Http\Requests\UpdateCustomFieldRequest;
use App\Http\Resources\CustomFieldResource;
use App\Models\CustomField;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomFieldController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', CustomField::class);

        return CustomFieldResource::collection(CustomField::query()->orderBy('created_at')->get());
    }

    public function store(StoreCustomFieldRequest $request): CustomFieldResource
    {
        $this->authorize('create', CustomField::class);

        return new CustomFieldResource($this->account($request)->customFields()->create($request->validated()));
    }

    public function update(UpdateCustomFieldRequest $request, CustomField $customField): CustomFieldResource
    {
        $this->authorize('update', $customField);

        $customField->fill($request->validated())->save();

        return new CustomFieldResource($customField);
    }

    public function destroy(CustomField $customField): JsonResponse
    {
        $this->authorize('delete', $customField);

        $customField->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}
