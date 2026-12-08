<?php

namespace App\Filament\Super\Resources\PlanResource\Pages;

use App\Filament\Super\Resources\PlanResource;
use App\Models\Plan;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditPlan extends EditRecord
{
    protected static string $resource = PlanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->hidden(function (): bool {
                    $record = $this->getRecord();

                    return $record instanceof Plan && $record->tenants()->exists();
                }),
        ];
    }
}
