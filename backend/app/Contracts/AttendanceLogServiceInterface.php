<?php

namespace App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface AttendanceLogServiceInterface
{
    /**
     * Fetch paginated checked-in ticket logs and aggregate statistics.
     *
     * @return array{paginator: LengthAwarePaginator, stats: array<string, int>}
     */
    public function getAttendanceLogs(
        ?string $search = null,
        ?string $userType = null,
        ?string $eventId = null,
        ?string $ticketCategory = null,
        int $perPage = 15,
        int $page = 1
    ): array;
}
