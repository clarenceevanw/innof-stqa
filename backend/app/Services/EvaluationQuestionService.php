<?php

namespace App\Services;

use App\Contracts\EvaluationQuestionServiceInterface;
use App\Enum\QuestionType;
use App\Models\Evaluation;
use App\Models\EvaluationQuestion;
use App\Models\Event;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EvaluationQuestionService implements EvaluationQuestionServiceInterface
{
    public function getByEvent(string $eventId): Collection
    {
        $event = Event::findOrFail($eventId);

        return $event->evaluationQuestions()
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->get();
    }

    public function create(string $eventId, array $data): EvaluationQuestion
    {
        $event = Event::findOrFail($eventId);

        $nextSortOrder = isset($data['sort_order'])
            ? (int) $data['sort_order']
            : ((int) $event->evaluationQuestions()->max('sort_order')) + 1;

        return $event->evaluationQuestions()->create(
            $this->buildQuestionPayload($data, $nextSortOrder)
        );
    }

    public function update(string $eventId, string $questionId, array $data): EvaluationQuestion
    {
        $question = EvaluationQuestion::where('event_id', $eventId)->findOrFail($questionId);

        // Preserve sort_order because ordering is handled exclusively by reorder().
        $payload = $this->buildQuestionPayload($data, $question->sort_order);
        unset($payload['sort_order']);

        $question->update($payload);

        return $question->fresh();
    }

    public function delete(string $eventId, string $questionId): void
    {
        $question = EvaluationQuestion::where('event_id', $eventId)->findOrFail($questionId);
        $question->delete();
    }

    public function reorder(string $eventId, array $questionIds): Collection
    {
        Event::findOrFail($eventId);

        $uniqueIds = array_values(array_unique($questionIds));
        $validCount = EvaluationQuestion::where('event_id', $eventId)
            ->whereIn('id', $uniqueIds)
            ->count();

        if ($validCount !== count($uniqueIds)) {
            throw ValidationException::withMessages([
                'question_ids' => ['Some questions do not belong to this event.'],
            ]);
        }

        DB::transaction(function () use ($eventId, $questionIds) {
            foreach ($questionIds as $index => $questionId) {
                EvaluationQuestion::where('event_id', $eventId)
                    ->where('id', $questionId)
                    ->update(['sort_order' => $index + 1]);
            }
        });

        return $this->getByEvent($eventId);
    }

    public function importFromEvent(string $targetEventId, string $sourceEventId): Collection
    {
        $targetEvent = Event::findOrFail($targetEventId);
        $sourceEvent = Event::findOrFail($sourceEventId);

        if ($targetEvent->id === $sourceEvent->id) {
            throw ValidationException::withMessages([
                'source_event_id' => ['Source event and target event must be different.'],
            ]);
        }

        return DB::transaction(function () use ($targetEvent, $sourceEvent) {
            $sourceQuestions = $sourceEvent->evaluationQuestions()
                ->orderBy('sort_order')
                ->orderBy('created_at')
                ->get();

            $clonedQuestions = collect();
            $nextSortOrder = ((int) $targetEvent->evaluationQuestions()->max('sort_order')) + 1;

            foreach ($sourceQuestions as $index => $question) {
                $clone = $question->replicate();
                $clone->event_id = $targetEvent->id;
                $clone->sort_order = $nextSortOrder + $index;
                $clone->save();
                $clonedQuestions->push($clone);
            }

            return $clonedQuestions;
        });
    }

    public function getResponses(string $eventId): array
    {
        $event = Event::findOrFail($eventId);
        $questions = $this->getByEvent($eventId);

        $evaluations = Evaluation::with([
            'eventRegistration.user',
            'evaluationAnswers.evaluationQuestion',
        ])
            ->whereHas('eventRegistration', function ($query) use ($eventId) {
                $query->where('event_id', $eventId);
            })
            ->latest()
            ->get();

        $summary = $questions->map(function (EvaluationQuestion $question) use ($evaluations) {
            $answers = $evaluations
                ->flatMap->evaluationAnswers
                ->where('evaluation_question_id', $question->id)
                ->pluck('answer_value')
                ->filter(fn ($value) => $value !== null && $value !== '');

            $stats = [
                'count' => $answers->count(),
                'average' => null,
                'distribution' => [],
            ];

            if ($question->type === QuestionType::RATING) {
                $numericAnswers = $answers->map(fn ($value) => (int) $value);
                $stats['average'] = $numericAnswers->count() > 0
                    ? round($numericAnswers->avg(), 2)
                    : null;
                $stats['distribution'] = collect(range(1, 5))
                    ->mapWithKeys(fn ($value) => [$value => $numericAnswers->filter(fn ($answer) => $answer === $value)->count()])
                    ->all();
            }

            if ($question->type === QuestionType::MULTIPLE_CHOICE) {
                $stats['distribution'] = collect($question->options ?? [])
                    ->mapWithKeys(fn ($option) => [$option => $answers->filter(fn ($answer) => $answer === $option)->count()])
                    ->all();
            }

            return [
                'question_id' => $question->id,
                'question_text' => $question->question_text,
                'type' => $question->type?->value ?? (string) $question->type,
                'stats' => $stats,
            ];
        })->values()->all();

        $rows = $evaluations->map(function (Evaluation $evaluation) {
            return [
                'id' => $evaluation->id,
                'submitted_at' => $evaluation->created_at?->toISOString(),
                'registration_id' => $evaluation->event_registration_id,
                'user' => [
                    'name' => $evaluation->eventRegistration?->user?->name,
                    'email' => $evaluation->eventRegistration?->user?->email,
                    'nrp' => $evaluation->eventRegistration?->user?->nrp,
                ],
                'answers' => $evaluation->evaluationAnswers->mapWithKeys(function ($answer) {
                    return [
                        $answer->evaluation_question_id => [
                            'question_text' => $answer->evaluationQuestion?->question_text,
                            'type' => $answer->evaluationQuestion?->type?->value,
                            'value' => $answer->answer_value,
                        ],
                    ];
                })->all(),
            ];
        })->values()->all();

        return [
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
            ],
            'questions' => $questions,
            'summary' => $summary,
            'responses' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function buildQuestionPayload(array $data, int $sortOrder): array
    {
        $isHeader = $data['type'] === QuestionType::HEADER->value;
        $isMultipleChoice = $data['type'] === QuestionType::MULTIPLE_CHOICE->value;

        return [
            'question_text' => $isHeader ? '' : ($data['question_text'] ?? ''),
            'type' => $data['type'],
            'options' => $isMultipleChoice ? ($data['options'] ?? []) : null,
            'is_required' => $data['is_required'] ?? true,
            'page_number' => $data['page_number'] ?? 1,
            'sort_order' => $sortOrder,
            'header_title' => $isHeader ? ($data['header_title'] ?? null) : null,
            'header_description' => $isHeader ? ($data['header_description'] ?? null) : null,
        ];
    }
}
