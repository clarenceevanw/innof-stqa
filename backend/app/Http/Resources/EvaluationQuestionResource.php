<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EvaluationQuestionResource extends JsonResource
{
    /**
     * Transform EvaluationQuestion into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'question_text' => $this->question_text,
            'type' => $this->type?->value ?? $this->type,
            'options' => $this->options,
            'is_required' => (bool) $this->is_required,
            'sort_order' => (int) $this->sort_order,
            'page_number' => (int) ($this->page_number ?? 1),
            'header_title' => $this->header_title,
            'header_description' => $this->header_description,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
