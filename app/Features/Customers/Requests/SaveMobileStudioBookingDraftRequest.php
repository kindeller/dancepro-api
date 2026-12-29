<?php

namespace App\Features\Customers\Requests;

use App\Features\Bookings\Requests\SaveStudioBookingDraftRequest;
use App\Features\Scheduling\Models\EventTypeDefinition;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaveMobileStudioBookingDraftRequest extends SaveStudioBookingDraftRequest
{
    protected function prepareForValidation(): void
    {
        $items = $this->input('items', []);
        if (! is_array($items) || collect($items)->contains(fn ($item) => ! is_array($item))) {
            throw ValidationException::withMessages(['items' => 'Enter a list of booking events.']);
        }
        $this->merge(['items' => collect($items)->map(function (array $item): array {
            unset($item['event_type_definition_id']);
            if (! empty($item['event_type_uuid'])) {
                if (! Str::isUuid($item['event_type_uuid'])) {
                    throw ValidationException::withMessages(['items' => 'Choose a valid event type.']);
                }
                $item['event_type_definition_id'] = EventTypeDefinition::where('uuid', $item['event_type_uuid'])->where('system_category', 'concert')->where('is_active', true)->firstOrFail()->id;
            }
            unset($item['event_type_uuid']);

            return $item;
        })->all()]);
        parent::prepareForValidation();
    }
}
