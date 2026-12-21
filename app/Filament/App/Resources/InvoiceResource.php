<?php

namespace App\Filament\App\Resources;

use App\Filament\App\Resources\InvoiceResource\Pages;
use App\Filament\Billing\InvoiceActions;
use App\Filament\Super\Resources\InvoiceResource as SuperInvoiceResource;
use App\Filament\Support\ChecksPermissions;
use App\Models\Invoice;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class InvoiceResource extends Resource
{
    use ChecksPermissions;

    protected static ?string $model = Invoice::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Tagihan';

    protected static ?string $modelLabel = 'tagihan';

    protected static ?string $pluralModelLabel = 'tagihan';

    protected static ?string $slug = 'invoices';

    protected static ?int $navigationSort = 15;

    public static function canViewAny(): bool
    {
        return static::allows('billing.view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns(SuperInvoiceResource::columns(showTenant: false))
            ->defaultSort('id', 'desc')
            ->actions(InvoiceActions::table(manage: false))
            ->bulkActions([])
            ->emptyStateHeading('Belum ada tagihan')
            ->emptyStateDescription('Tenant FreePass tidak ditagih. Invoice muncul di sini setelah Super Admin menerbitkannya.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInvoices::route('/'),
            'view' => Pages\ViewInvoice::route('/{record}'),
        ];
    }
}
