<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BackupSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'bucket' => ['required', 'string', 'max:255'],
            'endpoint' => ['required', 'url', 'starts_with:https://', 'max:255'],
            'region' => ['required', 'string', 'max:100'],
            'access_key_id' => ['nullable', 'string', 'max:255'],
            'secret_access_key' => ['nullable', 'string', 'max:4096'],
            'archive_password' => ['nullable', 'string', 'max:4096'],
            'remove_archive_password' => ['sometimes', Rule::in(['1', '0', 1, 0, true, false])],
        ];
    }
}
