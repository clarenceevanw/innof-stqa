<?php

namespace App\Contracts;

use App\Models\EvaluationQuestion;
use Illuminate\Support\Collection;

interface EvaluationQuestionServiceInterface
{
    /**
     * @return Collection<int, EvaluationQuestion>
     */
    public function getByEvent(string $eventId): Collection;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(string $eventId, array $data): EvaluationQuestion;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(string $eventId, string $questionId, array $data): EvaluationQuestion;

    public function delete(string $eventId, string $questionId): void;

    /**
     * @param  array<int, string>  $questionIds
     * @return Collection<int, EvaluationQuestion>
     */
    public function reorder(string $eventId, array $questionIds): Collection;

    /**
     * @return Collection<int, EvaluationQuestion>
     */
    public function importFromEvent(string $targetEventId, string $sourceEventId): Collection;

    /**
     * @return array<string, mixed>
     */
    public function getResponses(string $eventId): array;
}
