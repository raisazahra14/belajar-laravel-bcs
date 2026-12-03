<?php

namespace App\Http\Requests;

use App\Models\WebhookEndpoint;
use App\Rules\SafeWebhookUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWebhookEndpointRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'url' => ['required', 'string', 'max:2048', 'url:http,https', new SafeWebhookUrl],
            'secret' => ['nullable', 'string', 'max:255'],
            'clear_secret' => ['sometimes', 'boolean'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'string', 'distinct', Rule::in(WebhookEndpoint::AVAILABLE_EVENTS)],
            'timeout_seconds' => ['required', 'integer', 'min:1', 'max:30'],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:10'],
            'is_active' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama endpoint webhook wajib diisi.',
            'url.required' => 'URL tujuan webhook wajib diisi.',
            'url.url' => 'URL webhook harus valid dengan skema http:// atau https://.',
            'events.required' => 'Pilih minimal satu event pemicu webhook.',
            'events.min' => 'Pilih minimal satu event pemicu webhook.',
            'events.*.in' => 'Event pemicu webhook tidak dikenali.',
            'timeout_seconds.min' => 'Timeout minimal 1 detik.',
            'timeout_seconds.max' => 'Timeout maksimal 30 detik.',
            'max_attempts.min' => 'Maksimal percobaan minimal 1 kali.',
            'max_attempts.max' => 'Maksimal percobaan maksimal 10 kali.',
        ];
    }
}
