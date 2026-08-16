<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContactNoteRequest;
use App\Models\Contact;
use App\Models\ContactNote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContactNoteController extends Controller
{
    public function index(Request $request, Contact $contact): JsonResponse
    {
        $this->authorize('viewAny', [ContactNote::class, $contact]);

        $notes = $contact->notes()
            ->with('author:id,full_name')
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $notes]);
    }

    public function store(StoreContactNoteRequest $request, Contact $contact): JsonResponse
    {
        $this->authorize('create', [ContactNote::class, $contact]);

        $note = $contact->notes()->create([
            'account_id' => $contact->account_id,
            'user_id' => $this->user($request)->id,
            'note_text' => $request->input('note_text'),
        ]);

        return response()->json(['data' => $note->load('author:id,full_name')], 201);
    }

    public function update(StoreContactNoteRequest $request, Contact $contact, ContactNote $note): JsonResponse
    {
        $this->authorize('update', $note);

        $note->update(['note_text' => $request->input('note_text')]);

        return response()->json(['data' => $note->load('author:id,full_name')]);
    }

    public function destroy(Contact $contact, ContactNote $note): JsonResponse
    {
        $this->authorize('delete', $note);

        $note->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}
