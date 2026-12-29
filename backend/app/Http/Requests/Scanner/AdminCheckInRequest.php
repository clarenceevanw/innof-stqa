<?php

namespace App\Http\Requests\Scanner;

use App\Http\Requests\ApiRequest;

class AdminCheckInRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('scan_attendance') ?? false;
    }

    public function rules(): array
    {
        return [
            'token' => ['nullable', 'string'],
            'id' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'token.string' => 'Token QR harus berupa string.',
            'id.string' => 'ID tiket harus berupa string.',
        ];
    }
}
