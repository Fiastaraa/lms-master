<?php

namespace App\Filament\Super\Resources\InvoiceResource\Pages;

use App\Enums\InvoiceStatus;
use App\Filament\Super\Resources\InvoiceResource;
use App\Models\Invoice;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditInvoice extends EditRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('markPaid')
                ->label('Tandai lunas manual')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => auth()->user()?->can('markPaid', $this->getRecord()) ?? false)
                ->form(InvoiceResource::markPaidForm())
                ->action(function (array $data): void {
                    $record = $this->getRecord();

                    if ($record instanceof Invoice) {
                        InvoiceResource::markPaidRecord($record, $data);
                    }
                }),
            Actions\Action::make('downloadPdf')
                ->label('Unduh PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->url(fn (): string => route('super.invoices.pdf', $this->getRecord()))
                ->openUrlInNewTab(),
            Actions\DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        unset(
            $data['amount_idr'],
            $data['addon_amount_idr'],
            $data['number'],
            $data['tenant_id'],
            $data['plan_id'],
            $data['period_start'],
            $data['period_end'],
        );

        $record = $this->getRecord();

        if ($record instanceof Invoice && $record->status === InvoiceStatus::Paid) {
            unset($data['status'], $data['paid_at']);
        }

        return $data;
    }
}
