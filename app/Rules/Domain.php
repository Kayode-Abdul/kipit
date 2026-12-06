<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class Domain implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  \Closure(string, ?string = null): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = strtolower(trim((string) $value));
        $central = strtolower((string) (config('tenancy.central_domains')[0] ?? 'localhost'));

        if ($value === '' || $central === '') {
            $fail(__('validation.required', [
                'attribute' => $attribute,
            ]));

            return;
        }

        if (! str($value)->contains($central)) {
            $value = $value.'.'.$central;
        }

        // Escape the central domain so dots (e.g. kipitpos.com) are literal.
        $domainPattern = '/^[a-z](?:[a-z0-9]+(?:-[a-z0-9]+)*)?\.'.preg_quote($central, '/').'$/u';

        if (preg_match('/\s/', $value)) {
            $fail(__('validation.not_contain_space', [
                'attribute' => $attribute,
            ]));
        } elseif (! preg_match($domainPattern, $value)) {
            $fail(__('Use lowercase letters, numbers, and hyphens only (e.g. my-shop). Do not include spaces or the .com suffix.'));
        }
    }
}
