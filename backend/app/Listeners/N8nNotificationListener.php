<?php

namespace App\Listeners;

use App\Enum\StatusRegistration;
use App\Enum\TicketCategory;
use App\Events\RegistrationStatusUpdated;
use App\Events\RegistrationSubmitted;
use App\Events\TicketCheckedIn;
use App\Jobs\SendN8nWebhookJob;

class N8nNotificationListener
{
    /**
     * Create the event listener.
     */
    public function __construct()
    {
        //
    }

    public function handleRegistrationSubmitted(RegistrationSubmitted $event): void
    {
        $url = config('services.n8n.webhook_url_notification');
        $payload = [
            'event_type' => 'new_registration',
            'data' => [
                'user_name' => $event->registration->user->name ?? 'Unknown',
                'email' => $event->registration->user->email ?? 'Unknown',
                'event_name' => $event->type === 'event' ? ($event->registration->event->title ?? 'Event') : ($event->registration->competition->name ?? 'Competition'),
                'status' => $event->registration->status ?? 'PENDING',
                'message' => "🎉 Pendaftaran baru masuk dari {$event->registration->user->name} untuk {$event->type}!"
            ]
        ];

        dispatch(new SendN8nWebhookJob($payload, $url));
    }

    public function handleStatusUpdated(RegistrationStatusUpdated $event): void
    {
        $url = config('services.n8n.webhook_url_notification');
        $statusStr = $event->registration->status;
        $icon = $statusStr === StatusRegistration::VERIFIED ? '✅' : ($statusStr === StatusRegistration::REJECTED ? '❌' : '⚠️');
        
        $payload = [
            'event_type' => 'status_updated',
            'data' => [
                'user_name' => $event->registration->user->name ?? 'Unknown',
                'email' => $event->registration->user->email ?? 'Unknown',
                'event_name' => $event->type === 'event' ? ($event->registration->event->title ?? 'Event') : ($event->registration->competition->name ?? 'Competition'),
                'status' => $statusStr,
                'message' => "{$icon} Status pendaftaran {$event->registration->user->name} telah diperbarui menjadi {$statusStr->value}."
            ]
        ];

        dispatch(new SendN8nWebhookJob($payload, $url));
    }

    public function handleCheckedIn(TicketCheckedIn $event): void
    {
        $url = config('services.n8n.webhook_url_check_in');
        $ticket = $event->ticket;

        $ticket->loadMissing(['registration.event', 'registration.user']);

        $eventName = $ticket->registration?->event?->title ?? 'Event';
        $attendedStatus = $ticket->attended_status?->value ?? 'checked_in';
        $checkInAt = $ticket->check_in_at?->setTimezone('Asia/Jakarta')->toDateTimeString()
            ?? now()->setTimezone('Asia/Jakarta')->toDateTimeString();
        $userName = $ticket->registration?->user?->name ?? 'Unknown';

        $sheetData = [
            'Ticket Code'     => $ticket->ticket_code ?? (string) $ticket->id,
            'Category'        => $ticket->ticket_category?->value ?? TicketCategory::GUEST->value,
            'Registration By' => $userName,
            'Guest Name'      => $ticket->guest_name ?: $userName,
            'Attended Status' => $attendedStatus,
            'Check In At'     => $checkInAt,
        ];

        $payload = [
            'event_type'  => 'checked_in',
            'event_name'  => $eventName,
            'ticket_type' => 'Event Ticket',
            'data'        => $sheetData,
        ];

        dispatch(new SendN8nWebhookJob($payload, $url));
    }
}
