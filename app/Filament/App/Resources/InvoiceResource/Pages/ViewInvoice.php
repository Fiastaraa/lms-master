<?php

namespace App\Filament\App\Resources\InvoiceResource\Pages;

use App\Filament\App\Resources\InvoiceResource;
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
            Infolists\Components\TextEntry::make('plan.name')->label('Paket'),
            Infolists\Components\TextEntry::make('status')->label('Status')->formatStateUsing(fn ($state) => $state->label()),
            Infolists\Components\TextEntry::make('period_start')->label('Mulai')->date('d-m-Y'),
            Infolists\Components\TextEntry::make('period_end')->label('Sampai')->date('d-m-Y'),
            Infolists\Components\TextEntry::make('addon_amount_idr')->label('Add-on')->formatStateUsing(fn ($state): string => 'Rp '.number_format((int) $state, 0, ',', '.')),
        ]);
    }
}
