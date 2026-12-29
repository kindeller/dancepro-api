<?php

namespace App\Features\Programmes\Requests;

use App\Features\Programmes\Policies\ProgrammePolicy;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PairedVideoRequest extends ConcertVideoUploadRequest
{
    public function authorize(): bool
    {
        $event = $this->route('schedulingEvent');
        if ($event->event_type->value === 'competition') {
            return $this->user() && app(ProgrammePolicy::class)->upload($this->user(), $event);
        }

        return parent::authorize();
    }

    public function rules(): array
    {
        $competition = $this->route('schedulingEvent')->event_type->value === 'competition';
        if ($this->route()->getActionMethod() === 'capability') {
            return $competition ? ['role_uuid' => ['required', 'uuid']] : [];
        }
        if ($this->route()->getActionMethod() === 'complete') {
            return ['all_items_included' => ['required', 'accepted']];
        }
        if ($this->route()->getActionMethod() !== 'begin') {
            return $this->route('operation') === 'part'
                ? ['number' => ['required', 'integer', 'between:1,10000'], 'sha256' => ['required', 'regex:/^[a-f0-9]{64}$/']]
                : [];
        }
        $limit = (int) config('media.max_object_bytes');
        $rules = [
            'schema_version' => ['required', 'integer', 'in:1'],
            'batch_uuid' => ['required', 'uuid'],
            'files' => ['required', 'array', 'list', 'min:1', 'max:500'],
            'files.*' => ['array:file_uuid,preparation_uuid,profile,original,mobile'],
            'files.*.file_uuid' => ['required', 'uuid', 'distinct:ignore_case'],
            'files.*.preparation_uuid' => ['required', 'uuid', 'distinct:ignore_case'],
            'files.*.profile' => ['required', Rule::in([$competition ? 'apple-h264-aac-half-size-adaptive-v3' : 'apple-h264-aac-half-size-concert-720-v4'])],
            'files.*.original.file_name' => ['required', 'string', 'distinct:ignore_case', 'max:240',
                $competition ? 'regex:~^[^/\\\\\x00-\x1f\x7f]+\.(?:mp4|mov|m4v|mxf)$~i' : 'regex:~^[^/\\\\\x00-\x1f\x7f]+\.mp4$~i'],
            'files.*.original.content_type' => ['required', 'in:video/mp4,video/quicktime,application/mxf'],
            'files.*.mobile.file_name' => ['required', 'in:fallback.mp4'],
            'files.*.mobile.content_type' => ['required', 'in:video/mp4'],
        ];
        if ($competition) {
            $rules['plan_uuid'] = $rules['role_uuid'] = ['required', 'uuid'];
        }
        foreach (['original', 'mobile'] as $kind) {
            $rules["files.*.$kind"] = ['required', 'array:file_name,byte_count,sha256,content_type'];
            $rules["files.*.$kind.byte_count"] = ['required', 'integer', 'min:1', 'max:'.$limit];
            $rules["files.*.$kind.sha256"] = ['required', 'regex:/^[a-f0-9]{64}$/', ...($competition && $kind === 'original' ? ['distinct'] : [])];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->route()->getActionMethod() !== 'begin') {
                return;
            }
            foreach ($this->input('files') as $i => $file) {
                $original = $file['original'];
                $mime = match (strtolower(pathinfo($original['file_name'], PATHINFO_EXTENSION))) {
                    'mov' => 'video/quicktime', 'mxf' => 'application/mxf', default => 'video/mp4'
                };
                if ($mime !== $original['content_type'] || str_contains($original['file_name'], '..')) {
                    $validator->errors()->add("files.$i.original", 'Use the original video filename and type.');
                }
                if ($file['mobile']['byte_count'] * 2 > $original['byte_count'] || $file['mobile']['sha256'] === $original['sha256']) {
                    $validator->errors()->add("files.$i.mobile", 'The mobile video must be a separate file at most half the original size.');
                }
            }
        }];
    }
}
