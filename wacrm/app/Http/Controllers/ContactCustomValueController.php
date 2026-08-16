<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpsertContactCustomValuesRequest;
use App\Models\Contact;
use App\Models\CustomField;
use Illuminate\Http\JsonResponse;

class ContactCustomValueController extends Controller
{
    public function upsert(UpsertContactCustomValuesRequest $request, Contact $contact): JsonResponse
    {
        $this->authorize('update', $contact);

        $account = $this->account($request);

        foreach ($request->validated()['values'] as $item) {
            $field = CustomField::query()
                ->whereKey($item['custom_field_id'])
                ->where('account_id', $account->id)
                ->first();

            if ($field === null) {
                continue;
            }

            $contact->customValues()->updateOrCreate(
                ['custom_field_id' => $field->id],
                ['value' => $item['value']],
            );
        }

        $contact->load('customValues');

        return response()->json([
            'data' => $contact->customValues->map(fn ($value) => [
                'custom_field_id' => $value->custom_field_id,
                'value' => $value->value,
            ])->values(),
        ]);
    }
}
