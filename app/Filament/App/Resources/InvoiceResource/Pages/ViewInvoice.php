<?php

namespace App\Filament\App\Resources\InvoiceResource\Pages;

use App\Enums\InvoiceStatus;
use App\Filament\App\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Models\Tenant;
use Filament\Actions;
use Filament\Facades\Filament;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('downloadPdf')
                ->label('Unduh PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->url(function (): string {
                    $record = $this->getRecord();
                    $tenant = Filament::getTenant();

                    return route('tenant.invoices.pdf', [
                        'tenant' => $tenant instanceof Tenant ? $tenant : ($record instanceof Invoice ? $record->tenant_id : null),
                        'invoice' => $record,
                    ]);
                })
                ->openUrlInNewTab(),
        ];
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            TextEntry::make('number')->label('Nomor'),
            TextEntry::make('status')
                ->label('Status')
                ->formatStateUsing(fn ($state): string => $state instanceof InvoiceStatus ? $state->label() : (string) $state),
            TextEntry::make('period_start')
                ->label('Periode')
                ->formatStateUsing(function ($state, Invoice $record): string {
                    return $record->period_start?->translatedFormat('j F Y').' – '.$record->period_end?->translatedFormat('j F Y');
                }),
            TextEntry::make('due_at')->label('Jatuh tempo')->date('j F Y'),
            TextEntry::make('amount_idr')
                ->label('Harga paket')
                ->formatStateUsing(fn (int $state, Invoice $record): string => $record->formatIdr($state)),
            TextEntry::make('addon_amount_idr')
                ->label('Add-on kelas online')
                ->formatStateUsing(fn (int $state, Invoice $record): string => $record->formatIdr($state)),
            TextEntry::make('total')
                ->label('Total')
                ->state(fn (Invoice $record): string => $record->formattedTotal()),
        ]);
    }
}
