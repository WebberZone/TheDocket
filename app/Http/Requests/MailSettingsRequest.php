<?php

namespace App\Http\Requests;

use App\Services\MailSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MailSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function after(): array
    {
        return [
            function ($validator): void {
                if ($this->input('driver') === 'sendmail' && app(MailSettings::class)->sendmailBinary() === null) {
                    $validator->errors()->add('driver', __('This server has no built-in mail program Docket can use. Choose SMTP and enter your email provider’s details instead.'));
                }
            },
        ];
    }

    public function rules(): array
    {
        $smtp = $this->input('driver') === 'smtp';

        return [
            'driver' => ['required', Rule::in(MailSettings::DRIVERS)],
            'host' => [$smtp ? 'required' : 'nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-:\[\]]+$/'],
            'port' => [$smtp ? 'required' : 'nullable', 'integer', 'between:1,65535'],
            'encryption' => ['required', Rule::in(MailSettings::ENCRYPTIONS)],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:4096'],
            'remove_password' => ['sometimes', Rule::in(['1', '0', 1, 0, true, false])],
            'from_address' => ['required', 'email', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:255'],
        ];
    }
}
