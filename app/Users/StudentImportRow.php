<?php

namespace App\Users;

final class StudentImportRow
{
    public function __construct(
        public int $line,
        public ?string $username,
        public bool $created,
        public string $message,
        public ?string $password,
    ) {}

    /**
     * @return array{line: int, username: string|null, created: bool, message: string, password: string|null}
     */
    public function toArray(): array
    {
        return [
            'line' => $this->line,
            'username' => $this->username,
            'created' => $this->created,
            'message' => $this->message,
            'password' => $this->password,
        ];
    }
}
