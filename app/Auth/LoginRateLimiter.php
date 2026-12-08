<?php

namespace App\Auth;

use Illuminate\Support\Facades\RateLimiter;

class LoginRateLimiter
{
    public function key(?int $tenantId, string $identifier, string $ip): string
    {
        return implode('|', [
            'login',
            $tenantId === null ? 'platform' : (string) $tenantId,
            sha1($identifier),
            $ip,
        ]);
    }

    public function tooManyAttempts(string $key): bool
    {
        return RateLimiter::tooManyAttempts($key, $this->maxAttempts());
    }

    public function hit(string $key): void
    {
        RateLimiter::hit($key, $this->decaySeconds());
    }

    public function clear(string $key): void
    {
        RateLimiter::clear($key);
    }

    public function message(string $key): string
    {
        return LoginMessages::throttled(max(1, RateLimiter::availableIn($key)));
    }

    private function maxAttempts(): int
    {
        return max(1, (int) config('lms.login.max_attempts', 5));
    }

    private function decaySeconds(): int
    {
        return max(1, (int) config('lms.login.decay_seconds', 60));
    }
}
