<?php

namespace App\Auth;

use App\Models\User;

class LoginResult
{
    private function __construct(
        public ?User $user,
        public ?string $message,
    ) {}

    public static function success(User $user): self
    {
        return new self($user, null);
    }

    public static function failed(string $message): self
    {
        return new self(null, $message);
    }

    public function successful(): bool
    {
        return $this->user instanceof User;
    }
}
