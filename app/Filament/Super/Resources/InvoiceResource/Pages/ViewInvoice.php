<?php

namespace App\Filament\Super\Resources\InvoiceResource\Pages;

use App\Filament\Super\Resources\InvoiceResource;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\TextEntry::make('number')->label('Nomor'),
            Infolists\Components\TextEntry::make('tenant.name')->label('Tenant'),
            Infolists\Components\TextEntry::make('plan.name')->label('Paket'),
            Infolists\Components\TextEntry::make('status')->label('Status')->formatStateUsing(fn ($state) => $state->label()),
            Infolists\Components\TextEntry::make('period_start')->label('Mulai')->date('d-m-Y'),
            Infolists\Components\TextEntry::make('period_end')->label('Sampai')->date('d-m-Y'),
            Infolists\Components\TextEntry::make('amount_idr')->label('Harga paket')->formatStateUsing(fn ($state) => 'Rp '.number_format((int) $state, 0, ',', '.')),
            Infolists\Components\TextEntry::make('addon_amount_idr')->label('Add-on')->formatStateUsing(fn ($state) => 'Rp '.number_format((int) $state, 0, ',', '.')),
        ]);
    }
}
