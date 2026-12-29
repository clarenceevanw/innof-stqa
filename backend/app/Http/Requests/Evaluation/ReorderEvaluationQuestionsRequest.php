<?php

namespace App\Http\Requests\Evaluation;

use App\Http\Requests\ApiRequest;

class ReorderEvaluationQuestionsRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage_events') ?? false;
    }

    public function rules(): array
    {
        return [
            'question_ids' => ['required', 'array', 'min:1'],
            'question_ids.*' => ['required', 'exists:evaluation_questions,id'],
        ];
    }
}
