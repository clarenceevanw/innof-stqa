<?php

namespace App\Http\Requests\Evaluation;

use App\Enum\QuestionType;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

class SaveEvaluationQuestionRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage_events') ?? false;
    }

    public function rules(): array
    {
        $textValue = QuestionType::TEXT->value;
        $ratingValue = QuestionType::RATING->value;
        $multipleChoiceValue = QuestionType::MULTIPLE_CHOICE->value;
        $headerValue = QuestionType::HEADER->value;

        return [
            'type' => ['required', Rule::in([$ratingValue, $textValue, $multipleChoiceValue, $headerValue])],
            'question_text' => ["required_if:type,{$textValue},{$ratingValue}", 'nullable', 'string'],
            'options' => ["required_if:type,{$multipleChoiceValue}", 'nullable', 'array', 'min:2'],
            'options.*' => ["required_if:type,{$multipleChoiceValue}", 'nullable', 'string', 'max:255'],
            'header_title' => ["required_if:type,{$headerValue}", 'nullable', 'string', 'max:255'],
            'header_description' => ['nullable', 'string'],
            'is_required' => ['boolean'],
            'page_number' => ['nullable', 'integer', 'min:1'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
