<?php

namespace App\Features\Tracking\Requests;

use Illuminate\Validation\Rule;

class UpdateCompetitionTrackerBarRequest extends UpdateTaskTrackerBarRequest
{
    public function rules(): array
    {
        return array_replace(parent::rules(), [
            'panel' => ['required', Rule::in(['due', 'assignment', 'follow_up'])],
            'status' => ['prohibited'], 'status_override' => ['prohibited'],
            'completed_at' => ['prohibited'], 'completed_by_user_id' => ['prohibited'],
        ]);
    }
}
