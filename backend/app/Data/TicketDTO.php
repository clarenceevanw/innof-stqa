<?php

namespace App\Data;

class TicketDTO
{
    public function __construct(
        public readonly string $ticketCode,
        public readonly string $guestName,
        public readonly string $attendedStatus,
        public readonly ?string $checkInAt,
        public readonly ?string $checkOutAt,
        public readonly string $ticketCategory = 'guest',
    ) {}
}
