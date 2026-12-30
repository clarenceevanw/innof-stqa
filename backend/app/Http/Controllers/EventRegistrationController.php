<?php

namespace App\Http\Controllers;

use App\Contracts\EventRegistrationServiceInterface;
use App\Data\EventFilterDTO;
use App\Data\SaveDraftDTO;
use App\Enum\StatusRegistration;
use App\Exports\EventRegistrationsExport;
use App\Http\Requests\Admin\UpdateAttendanceRequest;
use App\Http\Requests\Admin\UpdateStatusRequest;
use App\Http\Requests\User\Register\SaveDraftRequest;
use App\Http\Requests\User\Register\SubmitEvaluationRequest;
use App\Http\Requests\User\Register\SubmitEventRequest;
use App\Http\Resources\EvaluationQuestionResource;
use App\Http\Resources\EventRegistrationResource;
use App\Http\Resources\EventTicketResource;
use App\Http\Resources\TicketResource;
use App\Services\Eligibility\EligibilityFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class EventRegistrationController extends Controller
{
    public function __construct(
        protected EventRegistrationServiceInterface $registrationService
    ) {}

    public function index(Request $request)
    {
        $filters = EventFilterDTO::fromRequest($request);
        $registrations = $this->registrationService->getAll($filters);
        $registrations->through(fn ($registration) => new EventRegistrationResource($registration));

        return $this->success("Data fetched successfully", $registrations);
    }

    public function exportRegistrations()
    {
        return Excel::download(new EventRegistrationsExport, 'event_registrations.xlsx');
    }

    public function checkStatus(Request $request, $key)
    {
        $user = $request->user();
        $event = $this->registrationService->findEvent($key);
        $registration = $this->registrationService->getDraft($user->id, $event->id);

        $userProfile = [
            'nrp'      => $user->nrp,
            'major'    => $user->major,
            'batch'    => $user->batch,
            'phone'    => $user->phone,
            'ktm_path' => $user->ktm_path,
            'id_card_path' => $user->id_card_path,
            'institution' => $user->institution
        ];

        if (!$registration || in_array($registration->status, [StatusRegistration::DRAFT, StatusRegistration::REJECTED], true)) {
            $eligibilityChecker = EligibilityFactory::make($event);
            if (!$eligibilityChecker->isEligible($event, $user)) {
                return $this->success(
                    $registration ? "Status registration fetched" : "Belum terdaftar",
                    [
                        'registration_id'   => $registration?->id,
                        'status'            => $registration ? $registration->status->value : 'UNREGISTERED',
                        'is_locked'         => true,
                        'draft_data'        => $registration ? ($registration->draft_data ?? (object)[]) : null,
                        'user_profile'      => $userProfile,
                        'eligibility_error' => $eligibilityChecker->getErrorMessage(),
                    ]
                );
            }
        }

        if (!$registration) {
            return $this->success("Belum terdaftar", [
                'status'       => 'UNREGISTERED',
                'is_locked'    => false,
                'draft_data'   => null,
                'user_profile' => $userProfile
            ]);
        }

        return $this->success("Status registration fetched", [
            'registration_id' => $registration->id,
            'status'          => $registration->status->value,
            'is_locked'       => $registration->status !== StatusRegistration::DRAFT,
            'draft_data'      => $registration->draft_data ?? (object)[],
            'user_profile'    => $userProfile
        ]);
    }
    
    public function saveDraft(SaveDraftRequest $request, $key)
    {
        $event = $this->registrationService->findEvent($key);
        $payload = $request->validated()['draft_data'] ?? [];

        $existingDraft = $this->registrationService->getDraft($request->user()->id, $event->id);
        if ($request->hasFile("draft_data.payment_proof")) {
            if ($existingDraft && isset($existingDraft->draft_data['payment_proof'])){
                $oldPath = $existingDraft->draft_data['payment_proof'];
                if (Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
            $path = $request->file("draft_data.payment_proof")->store('payments/draft', 'public');
            $payload['payment_proof'] = $path;
        } else {
            if ($existingDraft && isset($existingDraft->draft_data['payment_proof'])){
                $payload['payment_proof'] = $existingDraft->draft_data['payment_proof'];
            } else {
                $payload['payment_proof'] = null;
            }
        }
        
        $dto = new SaveDraftDTO(
            userId: $request->user()->id,
            activityId: $event->id,
            draftData: $payload
        );
        
        $registration = $this->registrationService->saveDraft($dto);

        return $this->success("Draft berhasil disimpan.", new EventRegistrationResource($registration));
    }

    public function submitFinal(SubmitEventRequest $request, $key)
    {
        $event = $this->registrationService->findEvent($key);

        $uploadedPaymentPath = null;
        if ($request->hasFile('payment_proof')) {
            $uploadedPaymentPath = $request->file('payment_proof')->store('payments', 'public');
        }

        $dto = $request->toDTO(
            userId: $request->user()->id,
            eventId: $event->id,
            uploadedPaymentPath: $uploadedPaymentPath
        );

        $registration = $this->registrationService->submitFinal($dto);

        return $this->success("Pendaftaran event berhasil disubmit.", new EventRegistrationResource($registration));
    }

    public function updateStatus(UpdateStatusRequest $request, $id)
    {
        $dto = $request->toDTO($id);
        $registration = $this->registrationService->updateStatus($dto);

        return $this->success("Status pendaftaran berhasil diubah", new EventRegistrationResource($registration));
    }

    public function updateAttendance(UpdateAttendanceRequest $request, $id)
    {
        $attended = $request->validated('attended');
        $registration = $this->registrationService->updateAttendance($id, $attended);

        return $this->success("Kehadiran berhasil diupdate", new EventRegistrationResource($registration));
    }

    public function updateTicketAttendance(UpdateAttendanceRequest $request, $id)
    {
        $attended = $request->validated('attended');
        $ticket = $this->registrationService->updateTicketAttendance($id, $attended);

        return $this->success("Kehadiran tiket berhasil diupdate", new TicketResource($ticket));
    }

    public function getEvaluationQuestions(Request $request, $key)
    {
        $event = $this->registrationService->findEvent($key);
        $questions = $this->registrationService->getEvaluationQuestions($event);

        return $this->success("Pertanyaan evaluasi berhasil diambil", EvaluationQuestionResource::collection($questions));
    }

    public function submitEvaluation(SubmitEvaluationRequest $request, $key)
    {
        $event = $this->registrationService->findEvent($key);
        $result = $this->registrationService->submitEvaluationAndCheckOut(
            $request->user(),
            $event->id,
            $request->validated('answers')
        );

        return $this->success($result['status'], $result);
    }

    public function getTickets(Request $request)
    {
        $tickets = $this->registrationService->getTickets();

        return $this->success("Tickets fetched successfully", EventTicketResource::collection($tickets));
    }
}
