<?php

namespace App\Services;

use App\Contracts\AttendanceServiceInterface;
use App\Contracts\EventRegistrationServiceInterface;
use App\Data\EventFilterDTO;
use App\Data\SaveDraftDTO;
use App\Data\SubmitEventDTO;
use App\Data\UpdateStatusDTO;
use App\Enum\AttendedStatus;
use App\Enum\QuestionType;
use App\Enum\StatusRegistration;
use App\Events\RegistrationStatusUpdated;
use App\Events\RegistrationSubmitted;
use App\Mail\RegistrationRejected;
use App\Mail\RegistrationVerified;
use App\Models\Evaluation;
use App\Models\EvaluationAnswer;
use App\Models\EvaluationQuestion;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\EventTicket;
use App\Models\User;
use App\Services\Eligibility\EligibilityFactory;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EventRegistrationService implements EventRegistrationServiceInterface
{
    public function __construct(
        protected EventRegistration $registration,
        protected AttendanceServiceInterface $attendanceService
    ) {}

    public function findEvent(string $key): Event
    {
        if (Str::isUuid($key)) {
            $event = Event::where('id', $key)->first();
        } else {
            $event = Event::where('slug', $key)->first();
        }

        if (!$event) {
            throw new ModelNotFoundException("Event dengan key '{$key}' tidak ditemukan.");
        }

        return $event;
    }

    public function getAll(EventFilterDTO $filter): LengthAwarePaginator
    {
        $query = $this->registration->query()
            ->with(['user', 'event', 'tickets'])
            ->where('status', '!=', StatusRegistration::DRAFT)
            ->latest();

        if ($filter->eventId) {
            $query->where('event_id', $filter->eventId);
        }

        if ($filter->status) {
            $query->where('status', $filter->status);
        }

        if ($filter->eventName) {
            $evtName = $filter->eventName;
            $query->whereHas('event', function ($q) use ($evtName) {
                $q->where('title', $evtName);
            });
        }

        if ($filter->userType) {
            $userType = $filter->userType;
            $query->whereHas('user', function ($q) use ($userType) {
                $q->where('type', $userType);
            });
        }

        if ($filter->participantType) {
            $type = $filter->participantType;
            $hasVerifiedCompetition = function ($q) {
                $q->whereHas('competitionRegistrations', function ($q2) {
                    $q2->where('status', StatusRegistration::VERIFIED->value);
                })->orWhereHas('competitionMembers', function ($q2) {
                    $q2->whereHas('registration', function ($q3) {
                        $q3->where('status', StatusRegistration::VERIFIED->value);
                    });
                });
            };

            if ($type === 'COMPETITION_PARTICIPANT') {
                $query->where(function($q) use ($hasVerifiedCompetition) {
                    $q->whereHas('tickets', function($qt) {
                        $qt->where('ticket_category', 'competition_participant');
                    })->orWhereHas('user', $hasVerifiedCompetition);
                });
            } elseif ($type === 'DFT22') {
                $query->whereHas('tickets', function($qt) {
                    $qt->where('ticket_category', 'dft22');
                });
            } elseif ($type === 'GUEST') {
                $query->where(function($q) use ($hasVerifiedCompetition) {
                    $q->whereHas('tickets', function($qt) {
                        $qt->where('ticket_category', 'guest');
                    })->orWhere(function($q2) use ($hasVerifiedCompetition) {
                        $q2->doesntHave('tickets')
                           ->whereDoesntHave('user', $hasVerifiedCompetition);
                    });
                });
            }
        }

        if ($filter->attendedStatus) {
            $attendedStatus = $filter->attendedStatus;
            $query->whereHas('tickets', function ($qt) use ($attendedStatus) {
                $qt->where('attended_status', $attendedStatus);
            });
        }

        if ($filter->search) {
            $search = $filter->search;
            $query->where(function($q) use ($search) {
                $q->whereHas('user', function ($userQ) use ($search) {
                    $userQ->where('name', 'like', '%' . $search . '%')
                      ->orWhere('email', 'like', '%' . $search . '%')
                      ->orWhere('nrp', 'like', '%' . $search . '%');
                })
                ->orWhereHas('event', function ($evtQ) use ($search) {
                    $evtQ->where('title', 'like', '%' . $search . '%');
                });
            });
        }

        return $query->paginate($filter->perPage)->withQueryString();
    }

    public function saveDraft(SaveDraftDTO $dto): EventRegistration
    {
        $registration = $this->registration->where('user_id', $dto->userId)
            ->where('event_id', $dto->activityId)
            ->first();

        if ($registration && !in_array($registration->status, [StatusRegistration::DRAFT, StatusRegistration::REJECTED])) {
            throw ValidationException::withMessages([
                'status' => ['Data sudah disubmit (Final). Anda tidak bisa mengubah data lagi.']
            ]);
        }

        $user = User::find($dto->userId);
        if (!$user) {
            throw ValidationException::withMessages([
                'user_id' => ['User tidak ditemukan.'],
            ]);
        }

        $event = $this->findEvent($dto->activityId);
        $eligibilityChecker = EligibilityFactory::make($event);
        if (!$eligibilityChecker->isEligible($event, $user)) {
            throw ValidationException::withMessages([
                'status' => [$eligibilityChecker->getErrorMessage()]
            ]);
        }

        $statusToSave = ($registration && $registration->status === StatusRegistration::REJECTED)
                        ? StatusRegistration::REJECTED
                        : StatusRegistration::DRAFT;

        return $this->registration->updateOrCreate(
            [
                'user_id' => $dto->userId,
                'event_id' => $dto->activityId,
            ],
            [
                'draft_data' => $dto->draftData,
                'status' => $statusToSave,
            ]
        );
    }

    public function getDraft(string $userId, string $eventId): ?EventRegistration
    {
        return $this->registration->where('user_id', $userId)
            ->where('event_id', $eventId)
            ->first();
    }

    public function submitFinal(SubmitEventDTO $dto): EventRegistration
    {
        $registration = $this->registration->with('user')
            ->where('user_id', $dto->userId)
            ->where('event_id', $dto->eventId)
            ->first();

        if ($registration && !in_array($registration->status, [StatusRegistration::DRAFT, StatusRegistration::REJECTED])) {
            throw ValidationException::withMessages([
                'status' => ['Anda sudah terdaftar di event ini. Pendaftaran sedang diproses atau sudah diverifikasi.']
            ]);
        }

        $user = User::find($dto->userId);
        if (!$user) {
            throw ValidationException::withMessages([
                'user_id' => ['User tidak ditemukan.'],
            ]);
        }

        $event = $this->findEvent($dto->eventId);
        $eligibilityChecker = EligibilityFactory::make($event);
        if (!$eligibilityChecker->isEligible($event, $user)) {
            throw ValidationException::withMessages([
                'status' => [$eligibilityChecker->getErrorMessage()]
            ]);
        }

        $draft = $registration ? ($registration->draft_data ?? []) : [];
        $rollbackActions = [];

        $processFile = function ($newPath, $draftPath, $masterPath, $targetFolder) use (&$rollbackActions) {
            if ($newPath) {
                if ($draftPath && Storage::disk('public')->exists($draftPath)) {
                    Storage::disk('public')->delete($draftPath);
                }

                $rollbackActions[] = function () use ($newPath) {
                    Storage::disk('public')->delete($newPath);
                    Log::info("Rollback: Menghapus file baru {$newPath}");
                };

                return $newPath;
            }

            if ($draftPath && Storage::disk('public')->exists($draftPath)) {
                if (str_contains($draftPath, '/draft/')) {
                    $filename  = basename($draftPath);
                    $finalPath = "{$targetFolder}/{$filename}";

                    try {
                        Storage::disk('public')->move($draftPath, $finalPath);

                        $rollbackActions[] = function () use ($finalPath, $draftPath) {
                            if (Storage::disk('public')->exists($finalPath)) {
                                Storage::disk('public')->move($finalPath, $draftPath);
                                Log::info("Rollback: Mengembalikan file {$finalPath} ke {$draftPath}");
                            }
                        };

                        return $finalPath;
                    } catch (\Exception $e) {
                        return $draftPath;
                    }
                }
                return $draftPath;
            }

            if ($masterPath) {
                return $masterPath;
            }

            return null;
        };

        $isFree = $event->price == 0;
        $finalPayment = $processFile($dto->paymentProof, $draft['payment_proof'] ?? null, null, 'payments');
        if (!$isFree && !$finalPayment) {
            throw ValidationException::withMessages(['payment_proof' => ['Bukti pembayaran wajib diupload.']]);
        }

        $guestNames = !empty($dto->guestNames)
            ? array_values(array_filter(array_map('trim', $dto->guestNames), fn ($name) => $name !== ''))
            : [$user->name];

        if (empty($guestNames)) {
            $guestNames = [$user->name];
        }

        DB::beginTransaction();
        try {
            $lockedEvent = Event::where('id', $dto->eventId)->lockForUpdate()->firstOrFail();

            if ($lockedEvent->close_registration_at && Carbon::now()->greaterThan($lockedEvent->close_registration_at)) {
                throw ValidationException::withMessages([
                    'status' => ['Mohon maaf, pendaftaran sudah ditutup.']
                ]);
            }

            $this->attendanceService->validateQuota(
                $lockedEvent,
                count($guestNames),
                $user,
                $registration?->id
            );

            $dataToSave = [
                'status'           => StatusRegistration::PENDING,
                'payment_proof'    => $finalPayment,
                'draft_data'       => null,
                'rejection_reason' => null,
            ];

            if ($registration) {
                $registration->update($dataToSave);
                $registration->tickets()->delete();
            } else {
                $dataToSave['user_id'] = $dto->userId;
                $dataToSave['event_id'] = $dto->eventId;
                $registration = $this->registration->create($dataToSave);
            }

            $this->attendanceService->generateTickets($registration, $guestNames);

            DB::commit();

            $registration->load(['user', 'event', 'tickets']);

            event(new RegistrationSubmitted($registration, 'event'));

            return $registration;
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error("Terjadi Error DB, Memulai File Rollback...");
            foreach ($rollbackActions as $rollback) {
                $rollback();
            }

            Log::error("Error Submit Final: " . $e->getMessage());

            throw $e;
        }
    }

    public function updateStatus(UpdateStatusDTO $dto): EventRegistration
    {
        $registration = $this->registration->with(['user', 'event', 'tickets'])
                            ->where('id', $dto->registrationId)
                            ->first();

        if (!$registration) {
            throw ValidationException::withMessages(['id' => ['Pendaftaran tidak ditemukan.']]);
        }

        if ($registration->status === StatusRegistration::VERIFIED) {
            throw ValidationException::withMessages(['status' => ['Pendaftaran sudah terverifikasi sebelumnya.']]);
        }

        $registration->update([
            'verified_by' => $dto->verifiedBy,
            'status' => StatusRegistration::from($dto->status),
            'rejection_reason' => $dto->status === StatusRegistration::REJECTED->value ? $dto->rejection_reason : null,
        ]);

        try {
            if ($dto->status === StatusRegistration::VERIFIED->value) {
                Mail::to($registration->user->email)->queue(new RegistrationVerified($registration));
            } elseif ($dto->status === StatusRegistration::REJECTED->value) {
                Mail::to($registration->user->email)->queue(new RegistrationRejected($registration, $dto->rejection_reason));
            }
        } catch (\Exception $e) {
            Log::error("Gagal mengirim email status pendaftaran event: " . $e->getMessage());
        }

        event(new RegistrationStatusUpdated($registration, 'event'));

        return $registration->fresh(['user', 'event', 'tickets']);
    }

    public function updateAttendance(string $id, string $attended): EventRegistration
    {
        return $this->attendanceService->updateRegistrationAttendance($id, AttendedStatus::from($attended));
    }

    public function updateTicketAttendance(string $ticketId, string $attended): EventTicket
    {
        return $this->attendanceService->updateTicketAttendance($ticketId, AttendedStatus::from($attended));
    }

    public function getEvaluationQuestions(Event $event): Collection
    {
        return $event->evaluationQuestions()
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->get();
    }

    public function submitEvaluationAndCheckOut(User $user, string $eventId, array $answers): array
    {
        $registration = EventRegistration::with(['event', 'tickets'])
            ->where('user_id', $user->id)
            ->where('event_id', $eventId)
            ->first();

        if (!$registration) {
            throw ValidationException::withMessages([
                'status' => ['ACCESS DENIED: Anda belum terdaftar di event ini.']
            ]);
        }

        if ($registration->status !== StatusRegistration::VERIFIED) {
            throw ValidationException::withMessages([
                'status' => ["ACCESS DENIED: Status pendaftaran Anda masih {$registration->status->value}."]
            ]);
        }

        if ($registration->evaluation()->exists()) {
            throw ValidationException::withMessages([
                'evaluation' => ['SESSION TERMINATED: Evaluasi untuk sesi ini sudah pernah disubmit.']
            ]);
        }

        $hasCheckedInTicket = $registration->tickets->contains(
            fn (EventTicket $ticket) => $ticket->attended_status === AttendedStatus::CHECKED_IN
        );

        if (!$hasCheckedInTicket) {
            $hasCheckedOutTicket = $registration->tickets->contains(
                fn (EventTicket $ticket) => $ticket->attended_status === AttendedStatus::CHECKED_OUT
            );

            if ($hasCheckedOutTicket) {
                throw ValidationException::withMessages([
                    'attended_status' => ['SESSION TERMINATED: Anda sudah melakukan Check-Out dan pengisian evaluasi sebelumnya.']
                ]);
            }

            throw ValidationException::withMessages([
                'attended_status' => ['PROTOCOL ERROR: Anda harus melakukan Check-In terlebih dahulu sebelum Check-Out.']
            ]);
        }

        $questions = EvaluationQuestion::where('event_id', $eventId)->get()->keyBy('id');
        $answerMap = collect($answers)->keyBy('question_id');

        // Filter out header questions (headers have no user answers)
        foreach ($questions as $question) {
            if ($question->type === QuestionType::HEADER) {
                continue;
            }

            $answer = $answerMap->get($question->id);
            $value = $answer['value'] ?? null;

            if ($question->is_required) {
                if ($value === null || $value === '') {
                    throw ValidationException::withMessages([
                        'answers' => ["Pertanyaan '{$question->question_text}' wajib diisi."]
                    ]);
                }
            }

            if ($value === null || $value === '') {
                continue;
            }

            if ($question->type === QuestionType::RATING && (!is_numeric($value) || (int) $value < 1 || (int) $value > 5)) {
                throw ValidationException::withMessages([
                    'answers' => ["Nilai rating untuk '{$question->question_text}' harus berada di antara 1 sampai 5."]
                ]);
            }

            if ($question->type === QuestionType::MULTIPLE_CHOICE && !in_array($value, $question->options ?? [], true)) {
                throw ValidationException::withMessages([
                    'answers' => ["Pilihan untuk '{$question->question_text}' tidak valid."]
                ]);
            }
        }

        DB::beginTransaction();
        try {
            $evaluation = Evaluation::create([
                'event_registration_id' => $registration->id,
            ]);

            foreach ($answers as $answer) {
                if (!isset($answer['question_id']) || !$questions->has($answer['question_id'])) {
                    continue;
                }

                $questionId = $answer['question_id'];
                $question = $questions->get($questionId);

                // Ignore header type payloads
                if ($question && $question->type === QuestionType::HEADER) {
                    continue;
                }

                $value = $answer['value'] ?? null;

                if ($value === null || $value === '') {
                    continue;
                }

                EvaluationAnswer::create([
                    'evaluation_id'          => $evaluation->id,
                    'evaluation_question_id' => $questionId,
                    'answer_value'           => is_array($value) ? json_encode($value) : $value,
                ]);
            }

            $this->attendanceService->checkOutRegistrationTickets($registration);

            DB::commit();

            return [
                'event_name' => $registration->event->title,
                'status'     => 'SESSION TERMINATED / CHECK-OUT SUCCESS',
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public function processCheckOutAndEvaluate(User $user, string $eventId, array $answers): array
    {
        return $this->submitEvaluationAndCheckOut($user, $eventId, $answers);
    }

    public function getTickets(): Collection
    {
        return EventTicket::with('registration.user')
            ->latest()
            ->get();
    }
}
