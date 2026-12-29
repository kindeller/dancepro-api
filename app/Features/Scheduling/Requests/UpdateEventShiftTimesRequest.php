<?php

namespace App\Features\Scheduling\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateEventShiftTimesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageScheduling') ?? false;
    }

    public function rules(): array
    {
        return [
            'shifts' => ['required', 'array', 'max:1000'],
            'shifts.*.uuid' => ['required', 'uuid', 'distinct', Rule::exists('scheduling_shifts', 'uuid')->where('scheduling_event_id', $this->route('schedulingEvent')->id)],
            'shifts.*.start_time' => ['nullable', 'required_with:shifts.*.finish_time', 'date_format:H:i'],
            'shifts.*.finish_time' => ['nullable', 'required_with:shifts.*.start_time', 'date_format:H:i'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $rows = $this->input('shifts', []);
            if (! is_array($rows)) {
                return;
            }
            $filled = false;
            foreach ($rows as $index => $row) {
                if (! is_array($row)) {
                    continue;
                }
                $start = $row['start_time'] ?? null;
                $finish = $row['finish_time'] ?? null;
                $filled = $filled || filled($start) || filled($finish);
                $shift = $this->route('schedulingEvent')->shifts->firstWhere('uuid', $row['uuid'] ?? null);
                $savedFinish = $shift?->estimated_finish_at?->copy()->subMinutes($shift->requires_set_down ? 20 : 0)->format('H:i');
                $unchanged = $shift?->starts_at?->format('H:i') === $start && $savedFinish === $finish;
                if (filled($start) && filled($finish) && $finish <= $start && ! $unchanged) {
                    $validator->errors()->add("shifts.$index.finish_time", 'Finish time must be after the start time.');
                }
            }
            if (! $filled) {
                $validator->errors()->add('shifts', 'Enter start and finish times for at least one shift.');
            }
        }];
    }
}
