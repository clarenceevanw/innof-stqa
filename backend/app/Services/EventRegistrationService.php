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
use Illuminate\Database\UniqueConstraintViolationException;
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
        $query = Event::where('is_active', true);

        if (Str::isUuid($key)) {
            $event = $query->where('id', $key)->first();
        } else {
            $event = $query->where('slug', $key)->first();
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
        $uploadedDraftPath = $dto->draftData['payment_proof'] ?? null;
        $cleanupUploadedDraft = function () use ($uploadedDraftPath): void {
            if (is_string($uploadedDraftPath) && $uploadedDraftPath !== '' && Storage::disk('public')->exists($uploadedDraftPath)) {
                Storage::disk('public')->delete($uploadedDraftPath);
            }
        };

        try {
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
                    'status' => [$eligibilityChecker->getErrorMessage()],
                ]);
            }

            $replacedDraftPath = null;

            $savedRegistration = DB::transaction(function () use ($dto, $uploadedDraftPath, &$replacedDraftPath) {
                $registration = $this->registration
                    ->where('user_id', $dto->userId)
                    ->where('event_id', $dto->activityId)
                    ->lockForUpdate()
                    ->first();

                $this->assertEditableStatus(
                    $registration,
                    'Data sudah disubmit (Final). Anda tidak bisa mengubah data lagi.'
                );

                $existingDraftPath = $registration?->draft_data['payment_proof'] ?? null;
                $draftToSave = $dto->draftData;

                if ($uploadedDraftPath) {
                    if ($existingDraftPath && $existingDraftPath !== $uploadedDraftPath) {
                        $replacedDraftPath = $existingDraftPath;
                    }
                } elseif (!array_key_exists('payment_proof', $draftToSave)) {
                    $draftToSave['payment_proof'] = $existingDraftPath;
                }

                $statusToSave = ($registration && $registration->status === StatusRegistration::REJECTED)
                    ? StatusRegistration::REJECTED
                    : StatusRegistration::DRAFT;

                if ($registration) {
                    $registration->update([
                        'draft_data' => $draftToSave,
                        'status' => $statusToSave,
                    ]);

                    return $registration;
                }

                return $this->registration->create([
                    'user_id' => $dto->userId,
                    'event_id' => $dto->activityId,
                    'draft_data' => $draftToSave,
                    'status' => $statusToSave,
                ]);
            });

            if (is_string($replacedDraftPath) && $replacedDraftPath !== '' && Storage::disk('public')->exists($replacedDraftPath)) {
                Storage::disk('public')->delete($replacedDraftPath);
            }

            return $savedRegistration;
        } catch (UniqueConstraintViolationException $e) {
            $cleanupUploadedDraft();

            throw ValidationException::withMessages([
                'status' => ['Data pendaftaran sedang diproses. Silakan muat ulang halaman.'],
            ]);
        } catch (\Throwable $e) {
            $cleanupUploadedDraft();

            throw $e;
        }
    }

    public function getDraft(string $userId, string $eventId): ?EventRegistration
    {
        return $this->registration->where('user_id', $userId)
            ->where('event_id', $eventId)
            ->first();
    }

    public function submitFinal(SubmitEventDTO $dto): EventRegistration
    {
        $rollbackActions = [];

        if ($dto->paymentProof) {
            $uploadedPath = $dto->paymentProof;
            $rollbackActions[] = function () use ($uploadedPath) {
                if (Storage::disk('public')->exists($uploadedPath)) {
                    Storage::disk('public')->delete($uploadedPath);
                    Log::info("Rollback: Menghapus file baru {$uploadedPath}");
                }
            };
        }

        try {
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
                    'status' => [$eligibilityChecker->getErrorMessage()],
                ]);
            }
        } catch (\Throwable $e) {
            $this->rollbackFiles($rollbackActions);
            throw $e;
        }

        $guestNames = !empty($dto->guestNames)
            ? array_values(array_filter(array_map('trim', $dto->guestNames), fn ($name) => $name !== ''))
            : [$user->name];

        if (empty($guestNames)) {
            $guestNames = [$user->name];
        }

        $replacedDraftPath = null;

        DB::beginTransaction();
        try {
            // Lock event first, then user's registration row in consistent order to serialize quota & prevent double-submit
            $lockedEvent = Event::where('id', $dto->eventId)->lockForUpdate()->firstOrFail();

            $registration = $this->registration
                ->where('user_id', $dto->userId)
                ->where('event_id', $dto->eventId)
                ->lockForUpdate()
                ->first();

            $this->assertEditableStatus(
                $registration,
                'Anda sudah terdaftar di event ini. Pendaftaran sedang diproses atau sudah diverifikasi.'
            );

            if ($lockedEvent->close_registration_at && Carbon::now()->greaterThan($lockedEvent->close_registration_at)) {
                throw ValidationException::withMessages([
                    'status' => ['Mohon maaf, pendaftaran sudah ditutup.'],
                ]);
            }

            $this->attendanceService->validateQuota(
                $lockedEvent,
                count($guestNames),
                $user,
                $registration?->id
            );

            $draft = $registration ? ($registration->draft_data ?? []) : [];
            $draftPaymentPath = $draft['payment_proof'] ?? null;
            $hasExistingDraftPayment = $draftPaymentPath && Storage::disk('public')->exists($draftPaymentPath);

            if ($lockedEvent->price > 0 && !$dto->paymentProof && !$hasExistingDraftPayment) {
                throw ValidationException::withMessages([
                    'payment_proof' => ['Bukti pembayaran wajib diupload.'],
                ]);
            }

            [$finalPayment, $replacedDraftPath] = $this->finalizePaymentProof(
                $dto->paymentProof,
                $draftPaymentPath,
                $rollbackActions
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
        } catch (UniqueConstraintViolationException $e) {
            DB::rollBack();
            $this->rollbackFiles($rollbackActions);

            throw ValidationException::withMessages([
                'status' => ['Anda sudah terdaftar di event ini. Pendaftaran sedang diproses atau sudah diverifikasi.'],
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->rollbackFiles($rollbackActions);

            Log::error('Error Submit Final: ' . $e->getMessage());

            throw $e;
        }

        if ($replacedDraftPath && Storage::disk('public')->exists($replacedDraftPath)) {
            Storage::disk('public')->delete($replacedDraftPath);
        }

        $registration->load(['user', 'event', 'tickets']);

        event(new RegistrationSubmitted($registration, 'event'));

        return $registration;
    }

    public function updateStatus(UpdateStatusDTO $dto): EventRegistration
    {
        $registration = DB::transaction(function () use ($dto) {
            $registration = $this->registration->with(['user', 'event', 'tickets'])
                ->where('id', $dto->registrationId)
                ->lockForUpdate()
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

            return $registration->fresh(['user', 'event', 'tickets']);
        });

        try {
            if ($dto->status === StatusRegistration::VERIFIED->value) {
                Mail::to($registration->user->email)->queue(new RegistrationVerified($registration));
            } elseif ($dto->status === StatusRegistration::REJECTED->value) {
                Mail::to($registration->user->email)->queue(new RegistrationRejected($registration, $dto->rejection_reason));
            }
        } catch (\Exception $e) {
            Log::error('Gagal mengirim email status pendaftaran event: ' . $e->getMessage());
        }

        event(new RegistrationStatusUpdated($registration, 'event'));

        return $registration;
    }

    private function assertEditableStatus(?EventRegistration $registration, string $message): void
    {
        if ($registration && !in_array($registration->status, [StatusRegistration::DRAFT, StatusRegistration::REJECTED], true)) {
            throw ValidationException::withMessages([
                'status' => [$message],
            ]);
        }
    }

    /**
     * @param  array<int, \Closure>  $rollbackActions
     * @return array{0: ?string, 1: ?string}
     */
    private function finalizePaymentProof(?string $newPath, ?string $draftPath, array &$rollbackActions): array
    {
        if ($newPath) {
            $replacedDraft = ($draftPath && $draftPath !== $newPath) ? $draftPath : null;
            return [$newPath, $replacedDraft];
        }

        if ($draftPath && Storage::disk('public')->exists($draftPath)) {
            $extension = strtolower(pathinfo($draftPath, PATHINFO_EXTENSION));
            if (!in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
                throw ValidationException::withMessages([
                    'payment_proof' => ['Bukti pembayaran harus berformat JPG, JPEG, atau PNG.'],
                ]);
            }

            if (str_contains($draftPath, '/draft/')) {
                $filename = basename($draftPath);
                $finalPath = "payments/{$filename}";

                try {
                    Storage::disk('public')->move($draftPath, $finalPath);

                    $rollbackActions[] = function () use ($finalPath, $draftPath) {
                        if (Storage::disk('public')->exists($finalPath)) {
                            Storage::disk('public')->move($finalPath, $draftPath);
                            Log::info("Rollback: Mengembalikan file {$finalPath} ke {$draftPath}");
                        }
                    };

                    return [$finalPath, null];
                } catch (\Exception $e) {
                    return [$draftPath, null];
                }
            }

            return [$draftPath, null];
        }

        return [null, null];
    }

    /**
     * @param  array<int, \Closure>  $rollbackActions
     */
    private function rollbackFiles(array $rollbackActions): void
    {
        if (empty($rollbackActions)) {
            return;
        }

        Log::error('Terjadi Error DB/Validasi, Memulai File Rollback...');
        foreach ($rollbackActions as $rollback) {
            $rollback();
        }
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
            $registration = EventRegistration::with(['event', 'tickets'])
                ->where('user_id', $user->id)
                ->where('event_id', $eventId)
                ->lockForUpdate()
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

            if ($registration->tickets->count() > 1) {
                throw ValidationException::withMessages([
                    'evaluation' => ['Evaluasi check-out hanya berlaku untuk pendaftaran single-ticket.']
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
        } catch (UniqueConstraintViolationException $e) {
            DB::rollBack();

            throw ValidationException::withMessages([
                'evaluation' => ['SESSION TERMINATED: Evaluasi untuk sesi ini sudah pernah disubmit.']
            ]);
        } catch (\Throwable $e) {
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
