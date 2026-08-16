<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImportContactsRequest;
use App\Http\Requests\StoreContactRequest;
use App\Http\Requests\UpdateContactRequest;
use App\Http\Resources\ContactResource;
use App\Models\Contact;
use App\Services\ContactImportService;
use App\Support\PhoneUtils;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class ContactController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Contact::class);

        $query = Contact::query();

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('phone_normalized', 'like', "%{$search}%");
            });
        }

        if ($tagId = $request->query('tag_id')) {
            $query->whereHas('tags', fn ($q) => $q->where('tags.id', $tagId));
        }

        return ContactResource::collection(
            $query->orderByDesc('created_at')->paginate(25)->withQueryString()
        );
    }

    public function show(Contact $contact): ContactResource
    {
        $this->authorize('view', $contact);

        $contact->load('tags', 'customValues');

        return new ContactResource($contact);
    }

    public function store(StoreContactRequest $request): ContactResource
    {
        $this->authorize('create', Contact::class);

        $account = $this->account($request);
        $normalized = PhoneUtils::normalize($request->input('phone'));

        if ($account->contacts()->where('phone_normalized', $normalized)->exists()) {
            throw ValidationException::withMessages([
                'phone' => 'A contact with this phone number already exists.',
            ]);
        }

        return new ContactResource($account->contacts()->create($request->validated()));
    }

    public function update(UpdateContactRequest $request, Contact $contact): ContactResource
    {
        $this->authorize('update', $contact);

        $normalized = PhoneUtils::normalize($request->input('phone'));

        if (Contact::query()->where('phone_normalized', $normalized)->whereKeyNot($contact->id)->exists()) {
            throw ValidationException::withMessages([
                'phone' => 'A contact with this phone number already exists.',
            ]);
        }

        $contact->fill($request->validated())->save();

        return new ContactResource($contact);
    }

    public function destroy(Contact $contact): JsonResponse
    {
        $this->authorize('delete', $contact);

        $contact->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function import(ImportContactsRequest $request, ContactImportService $importer): JsonResponse
    {
        $this->authorize('create', Contact::class);

        $user = $this->user($request);

        $result = $importer->import(
            $this->account($request),
            $user,
            $request->input('csv'),
            $user->role()?->canManageSettings() ?? false,
        );

        return response()->json(['data' => $result]);
    }
}
