<?php

namespace App\Rules;

use App\Services\WebhookUrlSecurityService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SafeWebhookUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        $result = app(WebhookUrlSecurityService::class)->validate($value);
        if (! $result['allowed']) {
            $fail($result['reason'] ?? 'URL webhook diblokir oleh kebijakan keamanan SSRF.');
        }
    }
}
