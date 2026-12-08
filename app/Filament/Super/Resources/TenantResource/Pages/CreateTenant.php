<?php

namespace App\Filament\Super\Resources\TenantResource\Pages;

use App\Filament\Super\Resources\TenantResource;
use App\Models\Tenant;
use App\Tenancy\TenantAdminProvisioner;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateTenant extends CreateRecord
{
    protected static string $resource = TenantResource::class;

    public ?string $adminName = null;

    public ?string $adminEmail = null;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->adminName = isset($data['admin_name']) ? (string) $data['admin_name'] : null;
        $this->adminEmail = isset($data['admin_email']) ? (string) $data['admin_email'] : null;
        unset($data['admin_name'], $data['admin_email']);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): Model {
            $record = parent::handleRecordCreation($data);

            if (! $record instanceof Tenant) {
                throw new \RuntimeException('Tenant tidak tersimpan.');
            }

            app(TenantAdminProvisioner::class)->provision(
                $record,
                (string) $this->adminName,
                (string) $this->adminEmail,
            );

            return $record;
        });
    }
}
