<?php

namespace App\Http\Requests\Scanner;

use App\Http\Requests\ApiRequest;

class UserCheckInRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'token.required' => 'QR Token wajib dikirim.',
            'token.string' => 'QR Token tidak valid.',
        ];
    }
}
