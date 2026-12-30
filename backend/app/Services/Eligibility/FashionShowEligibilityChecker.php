<?php

namespace App\Services\Eligibility;

use App\Contracts\EventEligibilityCheckerInterface;
use App\Enum\ParticipantType;
use App\Enum\StatusRegistration;
use App\Models\CompetitionMember;
use App\Models\Event;
use App\Models\User;

class FashionShowEligibilityChecker implements EventEligibilityCheckerInterface
{
    public function isEligible(Event $event, User $user): bool
    {
        $isVerifiedGroupMember = CompetitionMember::where('user_id', $user->id)
            ->whereHas('registration', function ($query) use ($user) {
                $query->where('status', StatusRegistration::VERIFIED)
                    ->where('user_id', '!=', $user->id)
                    ->whereHas('competition', function ($compQuery) {
                        $compQuery->where('participant_type', ParticipantType::GROUP->value);
                    });
            })
            ->exists();

        return !$isVerifiedGroupMember;
    }

    public function getErrorMessage(): string
    {
        return 'Pendaftaran Fashion Show untuk tim lomba kelompok (Restyling) hanya dapat dilakukan oleh ketua tim, karena tiket seluruh anggota kelompok dan pendamping sudah diwakili oleh ketua.';
    }
}
