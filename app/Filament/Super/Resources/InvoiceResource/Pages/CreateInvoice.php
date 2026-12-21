<?php

namespace App\Filament\Super\Resources\InvoiceResource\Pages;

use App\Billing\InvoiceIssuer;
use App\Filament\Super\Resources\InvoiceResource;
use App\Models\Tenant;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateInvoice extends CreateRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $tenant = Tenant::query()->findOrFail($data['tenant_id']);

        return app(InvoiceIssuer::class)->issue($tenant);
    }
}
