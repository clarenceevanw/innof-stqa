<?php

namespace App\Http\Controllers;

use App\Contracts\AttendanceLogServiceInterface;
use App\Http\Resources\AttendanceLogResource;
use Illuminate\Http\Request;

class AttendanceLogController extends Controller
{
    public function __construct(
        protected AttendanceLogServiceInterface $attendanceLogService
    ) {}

    public function index(Request $request)
    {
        $result = $this->attendanceLogService->getAttendanceLogs(
            search: $request->query('search'),
            userType: $request->query('user_type'),
            eventId: $request->query('event_id'),
            ticketCategory: $request->query('ticket_category'),
            perPage: max(1, (int) $request->query('per_page', 15)),
            page: max(1, (int) $request->query('page', 1))
        );

        $paginator = $result['paginator'];

        return $this->success('Attendance logs fetched successfully', [
            'data' => AttendanceLogResource::collection($paginator->getCollection())->resolve(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage() ?: 1,
            ],
            'stats' => $result['stats'],
        ]);
    }
}
