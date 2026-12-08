<?php

namespace App\Users;

use Illuminate\Support\Str;

class InitialPassword
{
    public function generate(): string
    {
        return Str::password(12, true, true, false);
    }
}
