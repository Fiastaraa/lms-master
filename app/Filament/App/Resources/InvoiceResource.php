<?php

namespace App\Filament\App\Resources;

use App\Enums\InvoiceStatus;
use App\Filament\App\Resources\InvoiceResource\Pages;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Tagihan';

    protected static ?string $modelLabel = 'tagihan';

    protected static ?string $pluralModelLabel = 'tagihan';

    protected static ?string $slug = 'invoices';

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $tenantOwnershipRelationshipName = 'tenant';

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('viewAny', Invoice::class);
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

    public static function canView(Model $record): bool
    {
        $user = auth()->user();

        return $user instanceof User && $record instanceof Invoice && $user->can('view', $record);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')
                    ->label('Nomor')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('period_start')
                    ->label('Periode')
                    ->formatStateUsing(fn ($state, Invoice $record): string => $record->period_start?->format('d M Y').' – '.$record->period_end?->format('d M Y')),
                Tables\Columns\TextColumn::make('total')
                    ->label('Total')
                    ->state(fn (Invoice $record): string => $record->formattedTotal()),
                Tables\Columns\TextColumn::make('due_at')
                    ->label('Jatuh tempo')
                    ->date('d M Y'),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (InvoiceStatus $state): string => $state->label())
                    ->color(fn (InvoiceStatus $state): string => match ($state) {
                        InvoiceStatus::Paid => 'success',
                        InvoiceStatus::Unpaid => 'warning',
                        InvoiceStatus::Expired => 'danger',
                        InvoiceStatus::Draft, InvoiceStatus::Void => 'gray',
                    }),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\Action::make('downloadPdf')
                    ->label('Unduh PDF')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(function (Invoice $record): string {
                        $tenant = Filament::getTenant();

                        return route('tenant.invoices.pdf', [
                            'tenant' => $tenant instanceof Tenant ? $tenant : $record->tenant_id,
                            'invoice' => $record,
                        ]);
                    })
                    ->openUrlInNewTab(),
            ])
            ->bulkActions([])
            ->emptyStateHeading('Belum ada tagihan');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInvoices::route('/'),
            'view' => Pages\ViewInvoice::route('/{record}'),
        ];
    }
}
