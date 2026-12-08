<?php

namespace App\Users;

use App\Models\User;

class ProvisionedUser
{
    public function __construct(
        public User $user,
        public ?string $plainPassword = null,
        public bool $invitationSent = false,
    ) {}
}
