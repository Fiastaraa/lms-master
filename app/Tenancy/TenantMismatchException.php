<?php

namespace App\Tenancy;

use Illuminate\Auth\Access\AuthorizationException;

class TenantMismatchException extends AuthorizationException
{
    public function __construct(string $message = 'Data itu milik bimbel lain.')
    {
        parent::__construct($message);

        $this->withStatus(403);
    }
}
