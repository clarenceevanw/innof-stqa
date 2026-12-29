<?php

namespace App\Http\Resources;

use App\Enum\TicketCategory;
use App\Enum\UserType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceLogResource extends JsonResource
{
    /**
     * Transform checked-in EventTicket into attendance log row.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $reg = $this->registration;
        $user = $reg?->user;
        $event = $reg?->event;
        $checkInTime = $this->check_in_at;

        return [
            'id' => $this->id,
            'source_type' => 'ticket',
            'user_name' => $this->guest_name ?: ($user?->name ?? 'N/A'),
            'user_type' => $user?->type?->value ?? $user?->type ?? UserType::GUEST->value,
            'email' => $user?->email,
            'institution' => $user?->institution ?? 'General Public',
            'ticket_code' => $this->ticket_code,
            'event_title' => $event?->title ?? 'N/A',
            'ticket_category' => $this->ticket_category?->value ?? TicketCategory::GUEST->value,
            'check_in_at' => $checkInTime?->toIso8601String(),
            'scan_date' => $checkInTime ? $checkInTime->format('d M Y') : '-',
            'scan_time' => $checkInTime ? $checkInTime->format('H:i:s') : '-',
        ];
    }
}
