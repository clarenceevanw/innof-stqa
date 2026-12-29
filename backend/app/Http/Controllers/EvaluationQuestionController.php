<?php

namespace App\Http\Controllers;

use App\Contracts\EvaluationQuestionServiceInterface;
use App\Http\Requests\Evaluation\ImportEvaluationQuestionsRequest;
use App\Http\Requests\Evaluation\ReorderEvaluationQuestionsRequest;
use App\Http\Requests\Evaluation\SaveEvaluationQuestionRequest;
use App\Http\Resources\EvaluationQuestionResource;
use App\Utils\HttpResponseCode;

class EvaluationQuestionController extends Controller
{
    public function __construct(
        protected EvaluationQuestionServiceInterface $questionService
    ) {}

    public function index(string $eventId)
    {
        $questions = $this->questionService->getByEvent($eventId);

        return $this->success('Questions fetched successfully', EvaluationQuestionResource::collection($questions));
    }

    public function store(SaveEvaluationQuestionRequest $request, string $eventId)
    {
        $question = $this->questionService->create($eventId, $request->validated());

        return $this->success(
            'Question created successfully',
            new EvaluationQuestionResource($question),
            HttpResponseCode::HTTP_CREATED
        );
    }

    public function update(SaveEvaluationQuestionRequest $request, string $eventId, string $id)
    {
        $question = $this->questionService->update($eventId, $id, $request->validated());

        return $this->success('Question updated successfully', new EvaluationQuestionResource($question));
    }

    public function destroy(string $eventId, string $id)
    {
        $this->questionService->delete($eventId, $id);

        return $this->success('Question deleted successfully');
    }

    public function reorder(ReorderEvaluationQuestionsRequest $request, string $eventId)
    {
        $questions = $this->questionService->reorder($eventId, $request->validated('question_ids'));

        return $this->success('Question order updated successfully', EvaluationQuestionResource::collection($questions));
    }

    public function importQuestions(ImportEvaluationQuestionsRequest $request, string $eventId)
    {
        $clonedQuestions = $this->questionService->importFromEvent(
            $eventId,
            $request->validated('source_event_id')
        );

        return $this->success('Questions imported successfully', EvaluationQuestionResource::collection($clonedQuestions));
    }

    public function responses(string $eventId)
    {
        $data = $this->questionService->getResponses($eventId);

        return $this->success('Evaluation responses fetched successfully', [
            'event' => $data['event'],
            'questions' => EvaluationQuestionResource::collection($data['questions']),
            'summary' => $data['summary'],
            'responses' => $data['responses'],
        ]);
    }
}
