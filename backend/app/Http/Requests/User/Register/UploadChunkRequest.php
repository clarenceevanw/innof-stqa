<?php

namespace App\Http\Requests\User\Register;

use App\Http\Requests\ApiRequest;

class UploadChunkRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:2048'],
            'file_id' => ['required', 'string', 'alpha_dash:ascii', 'max:100'],
            'file_type' => ['required', 'string', 'in:artwork,concept'],
            'chunk_index' => ['required', 'integer', 'min:0'],
            'total_chunks' => ['required', 'integer', 'min:1', 'gt:chunk_index'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.max' => 'Chunk file size cannot exceed 2MB.',
            'file_id.alpha_dash' => 'File ID format is invalid.',
            'total_chunks.gt' => 'Total chunks must be greater than chunk index.',
        ];
    }
}
