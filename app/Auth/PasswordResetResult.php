<?php

namespace App\Auth;

class PasswordResetResult
{
    private function __construct(
        public bool $successful,
        public string $message,
    ) {}

    public static function sent(string $message): self
    {
        return new self(true, $message);
    }

    public static function rejected(string $message): self
    {
        return new self(false, $message);
    }
}
