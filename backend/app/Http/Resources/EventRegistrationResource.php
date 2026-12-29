<?php

namespace App\Http\Resources;

use App\Enum\AttendedStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventRegistrationResource extends JsonResource
{
    /**
     * Transform the EventRegistration header resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ticketsLoaded = $this->relationLoaded('tickets');
        $tickets = $ticketsLoaded ? $this->tickets : collect();

        $summaryStatus = null;
        $summaryCheckInAt = null;
        $summaryCheckOutAt = null;

        if ($ticketsLoaded && $tickets->isNotEmpty()) {
            if ($tickets->count() === 1) {
                $ticket = $tickets->first();
                $summaryStatus = $ticket->attended_status?->value ?? AttendedStatus::PENDING->value;
                $summaryCheckInAt = $ticket->check_in_at?->toISOString();
                $summaryCheckOutAt = $ticket->check_out_at?->toISOString();
            } else {
                $allCheckedOut = $tickets->every(fn ($t) => $t->attended_status === AttendedStatus::CHECKED_OUT);
                $anyAttended = $tickets->contains(fn ($t) => in_array($t->attended_status, [AttendedStatus::CHECKED_IN, AttendedStatus::CHECKED_OUT], true));

                $summaryStatus = $allCheckedOut
                    ? AttendedStatus::CHECKED_OUT->value
                    : ($anyAttended ? AttendedStatus::CHECKED_IN->value : AttendedStatus::PENDING->value);

                $summaryCheckInAt = $tickets->pluck('check_in_at')->filter()->sort()->first()?->toISOString();
                $summaryCheckOutAt = $allCheckedOut
                    ? $tickets->pluck('check_out_at')->filter()->sortDesc()->first()?->toISOString()
                    : null;
            }
        }

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'event_id' => $this->event_id,
            'verified_by' => $this->verified_by,
            'draft_data' => $this->draft_data,
            'payment_proof' => $this->payment_proof,
            'status' => $this->status?->value ?? $this->status,
            'rejection_reason' => $this->rejection_reason,
            $this->mergeWhen($ticketsLoaded, [
                'attended_status' => $summaryStatus ?? AttendedStatus::PENDING->value,
                'check_in_at' => $summaryCheckInAt,
                'check_out_at' => $summaryCheckOutAt,
            ]),
            'user' => $this->whenLoaded('user'),
            'event' => $this->whenLoaded('event'),
            'tickets' => TicketResource::collection($this->whenLoaded('tickets')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
