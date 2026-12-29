<?php

namespace App\Mail;

use App\Contracts\AttendanceServiceInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class RegistrationVerified extends Mailable
{
    use Queueable, SerializesModels;

    public $registration;
    public $type;
    public $itemName;
    public $qrCodeUrl;

    public function __construct($registration)
    {
        $this->registration = $registration;

        if ($registration instanceof \App\Models\EventRegistration) {
            $registration->loadMissing(['event', 'user', 'tickets']);
            $this->type = 'EVENT';
            $this->itemName = $registration->event->title;
            $this->qrCodeUrl = null;
        } else {
            $this->type = 'COMPETITION';
            $this->itemName = $registration->competition->name;
            $this->qrCodeUrl = null;
        }
    }

    public function build()
    {
        $email = $this->subject('[ INNOFASHION 8 ] - PROTOCOL VERIFIED')
            ->view('mails.registration.verified', [
                // Keep template compatibility while attaching generated QR passes per ticket
                'qrCodeData' => null,
            ]);

        if ($this->type === 'EVENT') {
            $tickets = app(AttendanceServiceInterface::class)->getTickets($this->registration);

            $usePng = extension_loaded('imagick');
            $format = $usePng ? 'png' : 'svg';
            $extension = $usePng ? 'png' : 'svg';
            $mime = $usePng ? 'image/png' : 'image/svg+xml';

            $count = 1;
            foreach ($tickets as $ticket) {
                try {
                    $qrCodeData = (string) QrCode::format($format)
                        ->size(300)
                        ->margin(2)
                        ->generate($ticket->ticketCode);

                    $safeName = preg_replace('/[^A-Za-z0-9_-]+/', '_', $ticket->guestName) ?: 'Guest';
                    $filename = $count++ . '_Access_Pass_' . $safeName . '.' . $extension;

                    $email->attachData($qrCodeData, $filename, [
                        'mime' => $mime,
                    ]);
                } catch (\Throwable $e) {
                    Log::error("Gagal generate QR Code lokal untuk tiket {$ticket->ticketCode}: " . $e->getMessage());
                }
            }
        }

        return $email;
    }
}