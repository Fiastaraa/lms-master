<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class TenantSlug implements ValidationRule
{
    /**
     * Bentrok dengan panel /super, health check, dan path bawaan Laravel.
     *
     * @var list<string>
     */
    public const RESERVED = [
        'admin',
        'super',
        'up',
        'livewire',
        'storage',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $value) !== 1) {
            $fail('Slug hanya boleh huruf kecil, angka, dan tanda hubung.');

            return;
        }

        if (in_array($value, self::RESERVED, true)) {
            $fail('Slug ini dipakai sistem.');
        }
    }
}
