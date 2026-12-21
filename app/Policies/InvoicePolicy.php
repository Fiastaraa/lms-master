<?php

namespace App\Policies;

use App\Authorization\ActorPermission;
use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    public function viewAny(User $actor): bool
    {
        return ActorPermission::check($actor, 'billing.view');
    }

    public function view(User $actor, Invoice $invoice): bool
    {
        if (! ActorPermission::check($actor, 'billing.view')) {
            return false;
        }

        if ($actor->tenant_id === null) {
            return true;
        }

        return (int) $actor->tenant_id === (int) $invoice->tenant_id;
    }

    public function create(User $actor): bool
    {
        return $actor->tenant_id === null && ActorPermission::check($actor, 'billing.create');
    }

    public function update(User $actor, Invoice $invoice): bool
    {
        return $actor->tenant_id === null && ActorPermission::check($actor, 'billing.update');
    }

    public function delete(User $actor, Invoice $invoice): bool
    {
        return $actor->tenant_id === null && ActorPermission::check($actor, 'billing.delete');
    }

    public function pay(User $actor, Invoice $invoice): bool
    {
        return $actor->tenant_id !== null
            && (int) $actor->tenant_id === (int) $invoice->tenant_id
            && ActorPermission::check($actor, 'billing.pay');
    }
}
