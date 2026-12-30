<?php

namespace App\Http\Controllers;

use App\Data\CompetitionFilterDTO;
use App\Data\SaveDraftDTO;
use App\Enum\ParticipantType;
use App\Enum\RegionType;
use App\Enum\StatusRegistration;
use App\Enum\UserType;
use App\Http\Requests\Admin\UpdateStatusRequest;
use App\Http\Requests\User\Register\SaveCompetitionDraftRequest;
use App\Http\Requests\User\Register\SaveDraftRequest;
use App\Http\Requests\User\Register\SubmitCompetitionRequest;
use App\Http\Requests\User\Register\UploadChunkRequest;
use App\Http\Requests\User\SubmissionRequest;
use App\Services\CompetitionRegistrationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\CompetitionRegistrationsExport;

class CompetitionRegistrationController extends Controller
{
    protected $registrationService;

    public function __construct(CompetitionRegistrationService $competitionRegistrationService)
    {
        $this->registrationService = $competitionRegistrationService;
    }

    public function index(Request $request)
    {
        $filters = CompetitionFilterDTO::fromRequest($request);
        $registrations = $this->registrationService->getAll($filters);
        return $this->success("Data fetched successfully", $registrations);
    }

    public function exportRegistrations()
    {
        return Excel::download(new CompetitionRegistrationsExport, 'competition_registrations.xlsx');
    }

    public function checkStatus(Request $request, $key)
    {
        $user = $request->user();
        $competition = $this->registrationService->findCompetition($key);
        $registration = $this->registrationService->getDraft($user->id, $competition->id);

        $userProfile = [
            'name'         => $user->name,
            'email'        => $user->email,
            'type'         => $user->type,
            'nrp'          => $user->nrp,
            'major'        => $user->major,
            'batch'        => $user->batch,
            'phone'        => $user->phone,
            'ktm_path'     => $user->ktm_path,
            'id_card_path' => $user->id_card_path,
            'institution'  => $user->institution
        ];

        $ineligibilityReason = $this->registrationService->getIneligibilityReason($competition, $user);
        $isEligible = $ineligibilityReason === null;

        if (!$registration) {
            return $this->success("Belum terdaftar", [
                'status'               => 'UNREGISTERED',
                'is_locked'            => false,
                'is_eligible'          => $isEligible,
                'ineligibility_reason' => $ineligibilityReason,
                'draft_data'           => null,
                'user_profile'         => $userProfile
            ]);
        }

        $waLink = null;
        if ($registration->status === StatusRegistration::VERIFIED) {
            $waLink = $registration->region === RegionType::NATIONAL
                      ? $competition->wa_link_national
                      : $competition->wa_link_international;  
        }

        return $this->success("Status registration fetched", [
            'registration_id'      => $registration->id,
            'status'               => $registration->status->value,
            'is_locked'            => $registration->status !== StatusRegistration::DRAFT,
            'is_eligible'          => $isEligible, 
            'ineligibility_reason' => $ineligibilityReason,
            
            'region'               => $registration->region ?? null,
            'category'             => $registration->category ?? null,
            'group_name'           => $registration->group_name ?? null,
            
            'draft_data'           => $registration->draft_data ?? (object)[],
            'user_profile'         => $userProfile,
            'wa_link'              => $waLink,
            'members'              => $registration->members, 
            'submissions'          => $registration->submissions
        ]);
    }

    public function saveDraft(SaveCompetitionDraftRequest $request, $key)
    {
        $competition = $this->registrationService->findCompetition($key);

        if ($competition->registration_close_at && now()->greaterThan($competition->registration_close_at)) {
            return response()->json([
                'code' => 403,
                'success' => false,
                'message' => 'Masa pendaftaran kompetisi telah berakhir.',
                'errors' => ['status' => ['Masa pendaftaran kompetisi telah berakhir.']]
            ], 403);
        }

        $payload = $request->validated()['draft_data'] ?? [];
       
        $existingDraft = $this->registrationService->getDraft($request->user()->id, $competition->id);
        $oldDraftData = $existingDraft ? ($existingDraft->draft_data ?? []) : [];

        if (isset($payload['members']) && is_array($payload['members'])) {
            
            foreach ($payload['members'] as $index => $memberData) {
                $file = $request->file("draft_data.members.{$index}.id_card");
                
                if ($file && $file->isValid()) {
                    // Hapus draft lama kalau ada
                    if (isset($oldDraftData['members'][$index]['id_card'])) {
                        $oldPath = $oldDraftData['members'][$index]['id_card'];
                        if (Storage::disk('public')->exists($oldPath)) {
                            Storage::disk('public')->delete($oldPath);
                        }
                    }
                    
                    $path = $file->store('id_cards/draft', 'public');
                    $payload['members'][$index]['id_card'] = $path;

                } else {
                    // Kalau gak upload baru, kembaliin path lama (kalau ada)
                    if (isset($oldDraftData['members'][$index]['id_card'])) {
                        $payload['members'][$index]['id_card'] = $oldDraftData['members'][$index]['id_card'];
                    } else {
                        unset($payload['members'][$index]['id_card']); 
                    }
                }
            }
        }

        $dto = $request->toDTO(
            $request->user()->id,
            $competition->id,
            $payload 
        );

        $registration = $this->registrationService->saveDraft($dto);

        return $this->success("Draft berhasil disimpan", $registration);
    }

    public function submitFinal(SubmitCompetitionRequest $request, $key)
    {
        $competition = $this->registrationService->findCompetition($key);

        if ($competition->registration_close_at && now()->greaterThan($competition->registration_close_at)) {
            return response()->json([
                'code' => 403,
                'success' => false,
                'message' => 'Masa pendaftaran kompetisi telah berakhir.',
                'errors' => ['status' => ['Masa pendaftaran kompetisi telah berakhir.']]
            ], 403);
        }

        $memberFiles = [];
        $membersData = $request->validated('members', []);

        foreach ($membersData as $index => $memberData) {
            $file = $request->file("members.{$index}.id_card");

            if ($file && $file->isValid()) {
                $email = $memberData['email'] ?? null;

                if ($email) {
                    $path = $file->store('id_cards', 'public');
                    $memberFiles[$email] = $path;
                }
            }
        }

        $dto = $request->toDTO(
            $request->user()->id,
            $competition->id,
            $memberFiles
        );

        $registration = $this->registrationService->submitFinal($dto);

        return $this->success("Pendaftaran berhasil disubmit! Silakan tunggu verifikasi admin.", $registration);
    }

    public function updateStatus(UpdateStatusRequest $request, $id)
    {
        $dto = $request->toDTO($id);

        $registration = $this->registrationService->updateStatus($dto);

        return $this->success("Status pendaftaran berhasil diubah", $registration);
    }

    public function uploadSubmission(SubmissionRequest $request, $key)
    {
        $user = $request->user();
        $competition = $this->registrationService->findCompetition($key);

        if ($competition->submission_open_at && now()->lessThan($competition->submission_open_at)) {
            return response()->json([
                'code' => 403,
                'success' => false,
                'message' => 'Masa pengumpulan karya belum dibuka.',
                'errors' => ['status' => ['Masa pengumpulan karya belum dibuka.']]
            ], 403);
        }

        if ($competition->submission_close_at && now()->greaterThan($competition->submission_close_at)) {
            return response()->json([
                'code' => 403,
                'success' => false,
                'message' => 'Masa pengumpulan karya telah berakhir (Close Submission).',
                'errors' => ['status' => ['Masa pengumpulan karya telah berakhir.']]
            ], 403);
        }

        $this->registrationService->assertCanUploadSubmission($user->id, $competition->id);

        $fileId = basename((string) $request->validated('file_id'));

        $artworkTempPath = "temp/{$user->id}_{$fileId}_artwork.pdf";
        $conceptTempPath = "temp/{$user->id}_{$fileId}_concept.pdf";

        if (!Storage::disk('public')->exists($artworkTempPath) || !Storage::disk('public')->exists($conceptTempPath)) {
            return response()->json([
                'code' => 422,
                'success' => false,
                'message' => 'The artwork or concept failed to upload completely.',
                'errors' => ['artwork' => ['The artwork or concept failed to upload completely.']]
            ], 422);
        }

        if (Storage::disk('public')->size($artworkTempPath) > 5120 * 1024) {
            Storage::disk('public')->delete([$artworkTempPath, $conceptTempPath]);
            return response()->json(['code' => 422, 'success' => false, 'message' => 'Artwork file size cannot exceed 5MB.', 'errors' => ['artwork' => ['Artwork file size cannot exceed 5MB.']]], 422);
        }
        if (Storage::disk('public')->size($conceptTempPath) > 5120 * 1024) {
            Storage::disk('public')->delete([$artworkTempPath, $conceptTempPath]);
            return response()->json(['code' => 422, 'success' => false, 'message' => 'Concept file size cannot exceed 5MB.', 'errors' => ['concept' => ['Concept file size cannot exceed 5MB.']]], 422);
        }

        $userName = str_replace(' ', '_', $user->name);
        $competitionName = str_replace(' ', '_', $competition->name);
        $timestamp = now()->format('YmdHis');

        $artworkFileName = "{$userName}_{$competitionName}_{$timestamp}.pdf";
        $artworkPath = "submissions/artwork/{$artworkFileName}";
        Storage::disk('public')->move($artworkTempPath, $artworkPath);

        $conceptFileName = "{$userName}_Concept_{$competitionName}_{$timestamp}.pdf";
        $conceptPath = "submissions/concept/{$conceptFileName}";
        Storage::disk('public')->move($conceptTempPath, $conceptPath);

        $dto = $request->toDTO($user->id, $competition->id, $artworkPath, $conceptPath);

        $this->registrationService->uploadSubmission($dto);

        return $this->success("Karya dan Konsep berhasil dikumpulkan!");
    }

    public function uploadChunk(UploadChunkRequest $request, $key)
    {
        $user = $request->user();
        $competition = $this->registrationService->findCompetition($key);

        if ($competition->submission_open_at && now()->lessThan($competition->submission_open_at)) {
            return response()->json([
                'code' => 403,
                'success' => false,
                'message' => 'Masa pengumpulan karya belum dibuka.',
                'errors' => ['status' => ['Masa pengumpulan karya belum dibuka.']],
            ], 403);
        }

        if ($competition->submission_close_at && now()->greaterThan($competition->submission_close_at)) {
            return response()->json([
                'code' => 403,
                'success' => false,
                'message' => 'Masa pengumpulan karya telah berakhir (Close Submission).',
                'errors' => ['status' => ['Masa pengumpulan karya telah berakhir.']],
            ], 403);
        }

        $this->registrationService->assertCanUploadSubmission($user->id, $competition->id);

        $validated = $request->validated();
        $fileId = basename((string) $validated['file_id']);
        $fileType = $validated['file_type'];
        $chunkIndex = (int) $validated['chunk_index'];
        $totalChunks = (int) $validated['total_chunks'];
        $file = $request->file('file');

        $chunkDir = "chunks/{$user->id}/{$fileId}";
        $chunkFileName = "{$fileType}_{$chunkIndex}.part";

        $file->storeAs($chunkDir, $chunkFileName, 'local');

        $partPaths = [];
        for ($i = 0; $i < $totalChunks; $i++) {
            $partPath = "{$chunkDir}/{$fileType}_{$i}.part";
            if (!Storage::disk('local')->exists($partPath)) {
                return $this->success("Chunk {$chunkIndex} uploaded");
            }
            $partPaths[] = $partPath;
        }

        $mergedStream = fopen('php://temp', 'w+b');
        $totalMergedBytes = 0;
        foreach ($partPaths as $partPath) {
            $content = Storage::disk('local')->get($partPath);
            $totalMergedBytes += strlen($content);
            if ($totalMergedBytes > 5120 * 1024) {
                fclose($mergedStream);
                Storage::disk('local')->delete($partPaths);
                throw ValidationException::withMessages([
                    'file' => ['Merged PDF size cannot exceed 5MB.'],
                ]);
            }
            fwrite($mergedStream, $content);
        }

        rewind($mergedStream);
        $header = fread($mergedStream, 5);
        if ($header !== '%PDF-') {
            fclose($mergedStream);
            Storage::disk('local')->delete($partPaths);
            throw ValidationException::withMessages([
                'file' => ['Merged submission file must be a valid PDF document.'],
            ]);
        }

        rewind($mergedStream);
        $mergedTempPath = "temp/{$user->id}_{$fileId}_{$fileType}.pdf";
        Storage::disk('public')->put($mergedTempPath, $mergedStream);
        fclose($mergedStream);

        Storage::disk('local')->delete($partPaths);
        if (empty(Storage::disk('local')->files($chunkDir))) {
            Storage::disk('local')->deleteDirectory($chunkDir);
        }

        return $this->success("Chunk {$chunkIndex} uploaded");
    }
}
