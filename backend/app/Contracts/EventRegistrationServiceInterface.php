<?php

namespace App\Contracts;

use App\Data\EventFilterDTO;
use App\Data\SaveDraftDTO;
use App\Data\SubmitEventDTO;
use App\Data\UpdateStatusDTO;
use App\Models\EvaluationQuestion;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\EventTicket;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface EventRegistrationServiceInterface
{
    public function findEvent(string $key): Event;

    public function getAll(EventFilterDTO $filter): LengthAwarePaginator;

    public function saveDraft(SaveDraftDTO $dto): EventRegistration;

    public function getDraft(string $userId, string $eventId): ?EventRegistration;

    public function submitFinal(SubmitEventDTO $dto): EventRegistration;

    public function updateStatus(UpdateStatusDTO $dto): EventRegistration;

    public function updateAttendance(string $id, string $attended): EventRegistration;

    public function updateTicketAttendance(string $ticketId, string $attended): EventTicket;

    /**
     * @return Collection<int, EvaluationQuestion>
     */
    public function getEvaluationQuestions(Event $event): Collection;

    /**
     * @param  array<int, array<string, mixed>>  $answers
     * @return array<string, mixed>
     */
    public function submitEvaluationAndCheckOut(User $user, string $eventId, array $answers): array;

    /**
     * @return Collection<int, EventTicket>
     */
    public function getTickets(): Collection;
}
