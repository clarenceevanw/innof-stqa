<?php

namespace App\Http\Requests\Evaluation;

use App\Http\Requests\ApiRequest;

class ImportEvaluationQuestionsRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage_events') ?? false;
    }

    public function rules(): array
    {
        return [
            'source_event_id' => ['required', 'exists:events,id'],
        ];
    }
}
