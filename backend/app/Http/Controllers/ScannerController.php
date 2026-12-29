<?php

namespace App\Http\Controllers;

use App\Contracts\AttendanceServiceInterface;
use App\Http\Requests\Scanner\AdminCheckInRequest;
use App\Http\Requests\Scanner\UserCheckInRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

class ScannerController extends Controller
{
    public function __construct(
        protected AttendanceServiceInterface $attendanceService
    ) {}

    /**
     * Digunakan oleh panitia untuk scan QR code tiket.
     */
    public function adminCheckIn(AdminCheckInRequest $request)
    {
        $code = null;

        if ($request->filled('token')) {
            try {
                $payload = json_decode(Crypt::decryptString($request->validated('token')));
                $code = $payload->id ?? null;
            } catch (\Exception $e) {
                $code = $request->validated('token');
            }
        } else {
            $code = $request->validated('id');
        }

        if (!$code) {
            throw ValidationException::withMessages([
                'id' => ['ID atau Token wajib diisi.'],
            ]);
        }

        $data = $this->attendanceService->checkInByCode($code);

        $message = "ACCESS GRANTED. Selamat datang, {$data['user_name']} di {$data['type']} {$data['item_name']}.";

        return $this->success($message, $data);
    }

    public function userScanCheckIn(UserCheckInRequest $request)
    {
        try {
            $payload = json_decode(Crypt::decryptString($request->validated('token')));
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'token' => ['INVALID PROTOCOL: QR Code tidak valid atau rusak.'],
            ]);
        }

        if (!is_object($payload) || !isset($payload->type, $payload->event_id) || !property_exists($payload, 'exp')) {
            throw ValidationException::withMessages([
                'token' => ['INVALID PROTOCOL: Format QR Code tidak sesuai. Atribut type, event_id, dan exp wajib ada.'],
            ]);
        }

        if ($payload->type !== 'event') {
            throw ValidationException::withMessages([
                'token' => ["INVALID PROTOCOL: Tipe QR Code tidak dikenali ({$payload->type})."],
            ]);
        }

        if ($payload->exp > 0 && now()->timestamp > $payload->exp) {
            throw ValidationException::withMessages([
                'token' => ['EXPIRED PROTOCOL: QR Code sudah kadaluarsa. Silakan scan ulang.'],
            ]);
        }

        $result = $this->attendanceService->checkInUserAtEvent($request->user(), (string) $payload->event_id);

        return $this->success("ACCESS GRANTED. Kehadiran Anda telah dicatat untuk acara {$result['event_name']}.", $result);
    }
}
