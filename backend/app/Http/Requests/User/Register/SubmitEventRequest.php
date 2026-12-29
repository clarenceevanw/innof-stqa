<?php

namespace App\Http\Requests\User\Register;

use App\Data\SubmitEventDTO;
use App\Http\Requests\ApiRequest;

class SubmitEventRequest extends ApiRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'payment_proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
            'guest_names'   => ['nullable', 'array'],
            'guest_names.*' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            // Payment Proof
            'payment_proof.file' => 'Payment proof must be a valid file.',
            'payment_proof.mimes' => 'Payment proof must be in JPG, JPEG, or PNG format.',
            'payment_proof.max' => 'Payment proof file size cannot exceed 2MB.',
        ];
    }

    public function toDTO(
        string $userId, 
        string $eventId, 
        ?string $uploadedPaymentPath = null
    ): SubmitEventDTO
    {
        $data = $this->validated();

        return new SubmitEventDTO(
            userId: $userId,
            eventId: $eventId,
            
            paymentProof: $uploadedPaymentPath, 
            guestNames: $data['guest_names'] ?? null,
            
            // nrp: $data['nrp'] ?? null,
            // batch: $data['batch'] ?? null,
            // major: $data['major'] ?? null,
        );
    }
}
