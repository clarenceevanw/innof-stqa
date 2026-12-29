<?php

namespace App\Http\Requests\User\Register;

use App\Http\Requests\ApiRequest;

class SubmitEvaluationRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'answers' => ['present', 'array'],
            'answers.*.question_id' => ['required', 'exists:evaluation_questions,id'],
            'answers.*.value' => ['nullable'],
        ];
    }
}
