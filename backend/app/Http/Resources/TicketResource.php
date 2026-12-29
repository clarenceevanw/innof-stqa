<?php

namespace App\Http\Resources;

use App\Enum\AttendedStatus;
use App\Enum\TicketCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketResource extends JsonResource
{
    /**
     * Transform the EventTicket resource into a snake_case array for API/frontend consumption.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_registration_id' => $this->event_registration_id,
            'ticket_code' => $this->ticket_code,
            'guest_name' => $this->guest_name,
            'ticket_category' => $this->ticket_category?->value ?? TicketCategory::GUEST->value,
            'attended_status' => $this->attended_status?->value ?? AttendedStatus::PENDING->value,
            'check_in_at' => $this->check_in_at?->toISOString(),
            'check_out_at' => $this->check_out_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
