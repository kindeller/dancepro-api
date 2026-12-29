<?php

namespace App\Features\Scheduling\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EventAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageScheduling') ?? false;
    }

    public function rules(): array
    {
        return ['studio' => ['nullable', 'uuid', 'exists:studios,uuid'], 'search' => ['nullable', 'string', 'max:255'],
            'focus' => ['nullable', 'in:all,studio,competitions'],
            'events' => ['nullable', 'array', 'max:50'],
            'events.*' => ['required', 'uuid', 'distinct', Rule::exists('scheduling_events', 'uuid')->where('event_type', 'competition')],
            'day' => ['nullable', 'date_format:Y-m-d'],
            'type' => ['nullable', 'uuid'], 'status' => ['nullable', 'in:pending,draft,open,closed']];
    }
}
