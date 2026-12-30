<?php

namespace App\Services;

use App\Enum\ParticipantType;
use App\Enum\StatusRegistration;
use App\Models\CompetitionRegistration;
use App\Models\Event;
use App\Models\EventTicketRule;
use App\Models\User;
use Illuminate\Support\Collection;

class TicketRuleService
{
    /**
     * Menghitung batas maksimum tiket untuk User pada satu Event.
     */
    public static function calculateMaxTickets(Event $event, ?User $user): int
    {
        return self::calculateMaxTicketsMap(collect([$event]), $user)[$event->id]
            ?? (int) ($event->max_tickets_per_user ?? 1);
    }

    /**
     * Precompute batas maksimum tiket untuk banyak Event sekaligus (menghindari N+1 query).
     * Khusus lomba GROUP (Restyling), hanya ketua tim (registration.user_id) yang berstatus VERIFIED
     * yang mendapat kuota grup sebesar (jumlah anggota tim aktual + 1 pendamping), dibatasi rule max_tickets.
     *
     * @param  Collection<int, Event>  $events
     * @return array<string, int>
     */
    public static function calculateMaxTicketsMap(Collection $events, ?User $user): array
    {
        $result = [];
        foreach ($events as $event) {
            $result[$event->id] = (int) ($event->max_tickets_per_user ?? 1);
        }

        if ($events->isEmpty() || !$user) {
            return $result;
        }

        $verifiedLeaderRegs = CompetitionRegistration::with(['competition', 'members'])
            ->where('user_id', $user->id)
            ->where('status', StatusRegistration::VERIFIED)
            ->get();

        if ($verifiedLeaderRegs->isEmpty()) {
            return $result;
        }

        $leaderMaxBySlug = [];
        foreach ($verifiedLeaderRegs as $registration) {
            $competition = $registration->competition;
            if (!$competition) {
                continue;
            }

            $slug = $competition->slug;
            $cap = null;

            if ($competition->participant_type === ParticipantType::GROUP->value) {
                $otherMemberCount = $registration->members
                    ->where('user_id', '!=', $registration->user_id)
                    ->count();
                $teamSize = 1 + $otherMemberCount;
                $cap = $teamSize + 1;
            }

            $leaderMaxBySlug[$slug] = $cap;
        }

        $rules = EventTicketRule::whereIn('event_id', $events->pluck('id'))
            ->where('condition_type', 'competition')
            ->whereIn('condition_value', array_keys($leaderMaxBySlug))
            ->get();

        foreach ($events as $event) {
            $effectiveMax = (int) ($event->max_tickets_per_user ?? 1);

            foreach ($rules->where('event_id', $event->id) as $rule) {
                $ruleMax = (int) $rule->max_tickets;
                $teamCap = $leaderMaxBySlug[$rule->condition_value] ?? null;
                $allowedForRule = $teamCap !== null ? min($ruleMax, $teamCap) : $ruleMax;

                $effectiveMax = max($effectiveMax, $allowedForRule);
            }

            $result[$event->id] = $effectiveMax;
        }

        return $result;
    }
}
