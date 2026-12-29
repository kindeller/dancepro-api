<?php

namespace App\Features\Programmes\Requests;

class CompetitionVideoBatchRequest extends ProgrammeUploadRequest
{
    public function authorize(): bool
    {
        $batch = $this->route('batch');

        return parent::authorize() && (! $batch || ! $batch->paired_manifest);
    }

    public function rules(): array
    {
        return [];
    }
}
