<?php

namespace App\Billing;

interface SnapTokenClient
{
    /**
     * @param  array<string, mixed>  $params
     */
    public function token(array $params): string;
}
