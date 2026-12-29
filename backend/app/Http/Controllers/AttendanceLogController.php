<?php

namespace App\Http\Controllers;

use App\Models\EventTicket;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AttendanceLogController extends Controller
{
    public function index(Request $request)
    {
        $search   = $request->query('search');
        $userType = $request->query('user_type');
        $eventId  = $request->query('event_id');
        $ticketCategory = $request->query('ticket_category');
        $perPage  = max(1, (int) $request->query('per_page', 15));

        $ticketLogsQuery = EventTicket::with(['registration.user', 'registration.event'])
            ->whereNotNull('check_in_at');

        if ($search) {
            $ticketLogsQuery->where(function ($q) use ($search) {
                $q->where('guest_name', 'like', "%{$search}%")
                  ->orWhere('ticket_code', 'like', "%{$search}%")
                  ->orWhereHas('registration.user', function ($u) use ($search) {
                      $u->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                  });
            });
        }

        if ($userType && $userType !== 'ALL') {
            $ticketLogsQuery->whereHas('registration.user', function ($u) use ($userType) {
                $u->where('type', $userType);
            });
        }

        if ($eventId) {
            $ticketLogsQuery->whereHas('registration', function ($r) use ($eventId) {
                $r->where('event_id', $eventId);
            });
        }

        if ($ticketCategory && $ticketCategory !== 'ALL') {
            $ticketLogsQuery->where('ticket_category', $ticketCategory);
        }

        $mergedLogs = $ticketLogsQuery->orderByDesc('check_in_at')->get()->map(function ($ticket) {
            $reg  = $ticket->registration;
            $user = $reg ? $reg->user : null;
            $evt  = $reg ? $reg->event : null;

            $checkInTime = $ticket->check_in_at ? Carbon::parse($ticket->check_in_at) : null;

            return [
                'id'          => $ticket->id,
                'source_type' => 'ticket',
                'user_name'   => $ticket->guest_name ?: ($user ? $user->name : 'N/A'),
                'user_type'   => $user ? (is_object($user->type) ? $user->type->value : $user->type) : 'GUEST',
                'email'       => $user ? $user->email : null,
                'institution' => $user ? $user->institution : 'General Public',
                'ticket_code' => $ticket->ticket_code,
                'event_title' => $evt ? $evt->title : 'N/A',
                'ticket_category' => $ticket->ticket_category?->value ?? 'guest',
                'check_in_at' => $checkInTime ? $checkInTime->toIso8601String() : null,
                'scan_date'   => $checkInTime ? $checkInTime->format('d M Y') : '-',
                'scan_time'   => $checkInTime ? $checkInTime->format('H:i:s') : '-',
            ];
        })->values();

        // Calculate statistics
        $stats = [
            'total_scanned' => $mergedLogs->count(),
            'internal'      => $mergedLogs->where('user_type', 'INTERNAL')->count(),
            'external'      => $mergedLogs->where('user_type', 'EXTERNAL')->count(),
            'guest'         => $mergedLogs->where('user_type', 'GUEST')->count(),
            'total_dft22'   => $mergedLogs->where('ticket_category', 'dft22')->count(),
            'total_participant' => $mergedLogs->where('ticket_category', 'competition_participant')->count(),
            'total_guest_ticket' => $mergedLogs->where('ticket_category', 'guest')->count(),
        ];

        // Manual pagination
        $currentPage = max(1, (int) $request->query('page', 1));
        $total = $mergedLogs->count();
        $offset = ($currentPage - 1) * $perPage;
        $items = $mergedLogs->slice($offset, $perPage)->values();

        return $this->success('Attendance logs fetched successfully', [
            'data' => $items,
            'meta' => [
                'current_page' => $currentPage,
                'per_page'     => $perPage,
                'total'        => $total,
                'last_page'    => ceil($total / $perPage) ?: 1,
            ],
            'stats' => $stats,
        ]);
    }
}
