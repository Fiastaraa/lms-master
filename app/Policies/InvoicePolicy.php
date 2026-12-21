<?php

namespace App\Policies;

use App\Authorization\ActorPermission;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    public function viewAny(User $actor): bool
    {
        if (! ActorPermission::check($actor, 'billing.view')) {
            return false;
        }

        return ! $this->freepassActor($actor);
    }

    public function view(User $actor, Invoice $invoice): bool
    {
        if (! ActorPermission::check($actor, 'billing.view') || $this->freepassActor($actor)) {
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
        return $actor->tenant_id === null
            && $invoice->status !== InvoiceStatus::Paid
            && ActorPermission::check($actor, 'billing.delete');
    }

    public function markPaid(User $actor, Invoice $invoice): bool
    {
        return $invoice->status === InvoiceStatus::Unpaid && $this->update($actor, $invoice);
    }

    public function download(User $actor, Invoice $invoice): bool
    {
        return $this->view($actor, $invoice);
    }

    private function freepassActor(User $actor): bool
    {
        if ($actor->tenant_id === null) {
            return false;
        }

        $tenant = $actor->tenant;

        return $tenant !== null && ($tenant->is_freepass || (bool) $tenant->plan?->is_freepass);
    }
}
