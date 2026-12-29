<?php

namespace App\Data;

use Carbon\Carbon;

class EventDTO
{
    public function __construct(
        public readonly string $title,
        public readonly string $category,
        public readonly int $price,
        public readonly int $quota,
        public readonly Carbon $start_time,
        public readonly ?string $description = null,
        public readonly int $max_tickets_per_user = 1,
        public readonly ?string $venue = null,
        public readonly ?string $wa_link = null,
        public readonly ?Carbon $close_registration_at = null,
        public readonly bool $is_active = true,
        public readonly ?string $bank_name = null,
        public readonly ?string $bank_account_name = null,
        public readonly ?string $bank_account_number = null,
        public readonly ?string $transfer_note_format = null,
    ) {}
}