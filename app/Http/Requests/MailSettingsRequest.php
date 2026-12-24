<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Where to send a test email. The settings themselves are saved by each
 * provider's card.
 */
class MailSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['to' => ['nullable', 'email', 'max:255']];
    }
}
