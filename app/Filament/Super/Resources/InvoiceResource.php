<?php

namespace App\Filament\Super\Resources;

use App\Billing\InvoiceSchedule;
use App\Enums\InvoiceStatus;
use App\Filament\Billing\InvoiceActions;
use App\Filament\Super\Resources\InvoiceResource\Pages;
use App\Filament\Support\ChecksPermissions;
use App\Models\Invoice;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class InvoiceResource extends Resource
{
    use ChecksPermissions;

    protected static ?string $model = Invoice::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Invoice';

    protected static ?string $modelLabel = 'invoice';

    protected static ?string $pluralModelLabel = 'invoice';

    protected static ?string $slug = 'invoices';

    protected static ?int $navigationSort = 30;

    public static function canViewAny(): bool
    {
        return static::allows('billing.view');
    }

    public static function canCreate(): bool
    {
        return static::allows('billing.create');
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof Invoice
            && $record->status === InvoiceStatus::Void
            && static::allows('billing.delete');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('tenant_id')
                ->label('Tenant')
                ->options(fn (): array => app(InvoiceSchedule::class)
                    ->query()
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns(self::columns(showTenant: true))
            ->defaultSort('id', 'desc')
            ->actions(InvoiceActions::table(manage: true))
            ->bulkActions([]);
    }

    /**
     * @return list<Tables\Columns\Column>
     */
    public static function columns(bool $showTenant): array
    {
        $columns = [
            Tables\Columns\TextColumn::make('number')
                ->label('Nomor')
                ->searchable()
                ->sortable(),
        ];

        if ($showTenant) {
            $columns[] = Tables\Columns\TextColumn::make('tenant.name')
                ->label('Tenant')
                ->searchable();
        }

        return [
            ...$columns,
            Tables\Columns\TextColumn::make('period_start')
                ->label('Periode')
                ->formatStateUsing(fn (mixed $state, Invoice $record): string => $record->period_start->format('d-m-Y').' – '.$record->period_end->format('d-m-Y')),
            Tables\Columns\TextColumn::make('amount_idr')
                ->label('Total')
                ->formatStateUsing(fn (mixed $state, Invoice $record): string => 'Rp '.number_format($record->totalIdr(), 0, ',', '.')),
            Tables\Columns\TextColumn::make('status')
                ->label('Status')
                ->badge()
                ->formatStateUsing(fn (InvoiceStatus $state): string => $state->label()),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInvoices::route('/'),
            'create' => Pages\CreateInvoice::route('/create'),
            'view' => Pages\ViewInvoice::route('/{record}'),
        ];
    }
}
