<?php

namespace App\Filament\Super\Resources\InvoiceResource\Pages;

use App\Billing\IssueInvoice;
use App\Filament\Super\Resources\InvoiceResource;
use App\Models\Tenant;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class CreateInvoice extends CreateRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $tenant = Tenant::query()->findOrFail($data['tenant_id']);

        try {
            return app(IssueInvoice::class)->create(
                $tenant,
                Carbon::parse($data['period_start']),
                Carbon::parse($data['period_end']),
                Carbon::parse($data['due_at']),
            );
        } catch (ValidationException $exception) {
            $messages = [];

            foreach ($exception->errors() as $key => $errors) {
                $messages[str_starts_with($key, 'data.') ? $key : 'data.'.$key] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
    }
}
