<?php

namespace App\Features\Customers\Requests;

use App\Features\Bookings\Requests\StoreConcertBookingRequest;
use App\Features\Scheduling\Models\EventTypeDefinition;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StoreMobileStudioBookingRequest extends StoreConcertBookingRequest
{
    protected function prepareForValidation(): void
    {
        if (! is_array($this->input('items', [])) || collect($this->input('items', []))->contains(fn ($item) => ! is_array($item))) {
            throw ValidationException::withMessages(['items' => 'Enter a list of booking events.']);
        }
        $this->merge(['studio' => $this->route('studio')->uuid, 'items' => collect($this->input('items', []))->map(function ($item) {
            if (! is_array($item)) {
                return $item;
            }
            unset($item['event_type_definition_id']);
            if (isset($item['event_type_uuid']) && ! Str::isUuid($item['event_type_uuid'])) {
                throw ValidationException::withMessages(['items' => 'Choose a valid event type.']);
            }
            if (! empty($item['event_type_uuid'])) {
                $item['event_type_definition_id'] = EventTypeDefinition::where('uuid', $item['event_type_uuid'])->where('is_active', true)->where('system_category', 'concert')->value('id') ?? -1;
            }
            unset($item['event_type_uuid']);

            return $item;
        })->all()]);
        parent::prepareForValidation();
    }
}
