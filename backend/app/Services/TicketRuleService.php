<?php

namespace App\Services;

use App\Enum\StatusRegistration;
use App\Models\Event;
use App\Models\EventTicketRule;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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

        $verifiedCompetitionSlugs = self::getVerifiedCompetitionSlugs($user);
        if (empty($verifiedCompetitionSlugs)) {
            return $result;
        }

        $ruleMaxByEvent = EventTicketRule::whereIn('event_id', $events->pluck('id'))
            ->where('condition_type', 'competition')
            ->whereIn('condition_value', $verifiedCompetitionSlugs)
            ->selectRaw('event_id, MAX(max_tickets) as max_rule_tickets')
            ->groupBy('event_id')
            ->pluck('max_rule_tickets', 'event_id');

        foreach ($events as $event) {
            $defaultMax = (int) ($event->max_tickets_per_user ?? 1);
            $ruleMax = (int) ($ruleMaxByEvent[$event->id] ?? 0);
            $result[$event->id] = max($defaultMax, $ruleMax);
        }

        return $result;
    }

    /**
     * @return array<int, string>
     */
    private static function getVerifiedCompetitionSlugs(User $user): array
    {
        $asMainRegistrantSlugs = DB::table('competition_registrations')
            ->join('competitions', 'competition_registrations.competition_id', '=', 'competitions.id')
            ->where('competition_registrations.user_id', $user->id)
            ->where('competition_registrations.status', StatusRegistration::VERIFIED->value)
            ->pluck('competitions.slug')
            ->toArray();

        $asMemberSlugs = DB::table('competition_members')
            ->join('competition_registrations', 'competition_members.registration_id', '=', 'competition_registrations.id')
            ->join('competitions', 'competition_registrations.competition_id', '=', 'competitions.id')
            ->where('competition_members.user_id', $user->id)
            ->where('competition_registrations.status', StatusRegistration::VERIFIED->value)
            ->pluck('competitions.slug')
            ->toArray();

        return array_values(array_unique(array_merge($asMainRegistrantSlugs, $asMemberSlugs)));
    }
}
