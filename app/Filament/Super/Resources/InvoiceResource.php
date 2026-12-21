<?php

namespace App\Filament\Super\Resources;

use App\Billing\MarkInvoicePaid;
use App\Enums\InvoiceStatus;
use App\Enums\TenantStatus;
use App\Filament\Super\Resources\InvoiceResource\Pages;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Tagihan';

    protected static ?string $modelLabel = 'tagihan';

    protected static ?string $pluralModelLabel = 'tagihan';

    protected static ?string $slug = 'invoices';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'number';

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('viewAny', Invoice::class);
    }

    public static function canCreate(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('create', Invoice::class);
    }

    public static function canEdit(Model $record): bool
    {
        $user = auth()->user();

        return $user instanceof User && $record instanceof Invoice && $user->can('update', $record);
    }

    public static function canDelete(Model $record): bool
    {
        $user = auth()->user();

        return $user instanceof User && $record instanceof Invoice && $user->can('delete', $record);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('tenant_id')
                ->label('Tenant')
                ->options(fn (): array => Tenant::query()
                    ->where('is_freepass', false)
                    ->where('status', TenantStatus::Active)
                    ->whereHas('plan', function (Builder $plan): void {
                        $plan->where('is_freepass', false);
                    })
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->required()
                ->visibleOn('create'),
            Forms\Components\TextInput::make('number')
                ->label('Nomor')
                ->disabled()
                ->dehydrated(false)
                ->visibleOn('edit'),
            Forms\Components\DatePicker::make('period_start')
                ->label('Awal periode')
                ->required()
                ->native(true)
                ->disabledOn('edit'),
            Forms\Components\DatePicker::make('period_end')
                ->label('Akhir periode')
                ->required()
                ->native(true)
                ->disabledOn('edit'),
            Forms\Components\DatePicker::make('due_at')
                ->label('Jatuh tempo')
                ->required()
                ->native(true),
            Forms\Components\Placeholder::make('pricing_hint')
                ->label('Total')
                ->content('Dihitung dari harga paket sesuai interval, ditambah harga add-on jika add-on kelas online tenant aktif. Invoice yang sudah terbit tidak berubah saat harga paket diubah.')
                ->visibleOn('create'),
            Forms\Components\TextInput::make('amount_idr')
                ->label('Harga paket')
                ->disabled()
                ->dehydrated(false)
                ->formatStateUsing(fn (?int $state, ?Invoice $record): string => $record instanceof Invoice ? $record->formatIdr((int) $state) : '')
                ->visibleOn('edit'),
            Forms\Components\TextInput::make('addon_amount_idr')
                ->label('Add-on kelas online')
                ->disabled()
                ->dehydrated(false)
                ->formatStateUsing(fn (?int $state, ?Invoice $record): string => $record instanceof Invoice ? $record->formatIdr((int) $state) : '')
                ->visibleOn('edit'),
            Forms\Components\Select::make('status')
                ->label('Status')
                ->options(function (?Invoice $record): array {
                    return collect(InvoiceStatus::cases())
                        ->reject(fn (InvoiceStatus $status): bool => $status === InvoiceStatus::Paid && $record?->status !== InvoiceStatus::Paid)
                        ->mapWithKeys(fn (InvoiceStatus $status): array => [$status->value => $status->label()])
                        ->all();
                })
                ->disabled(fn (?Invoice $record): bool => $record?->status === InvoiceStatus::Paid)
                ->dehydrated(fn (?Invoice $record): bool => $record?->status !== InvoiceStatus::Paid)
                ->visibleOn('edit'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')
                    ->label('Nomor')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('tenant.name')
                    ->label('Tenant')
                    ->searchable(),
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
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options(collect(InvoiceStatus::cases())->mapWithKeys(
                        fn (InvoiceStatus $status): array => [$status->value => $status->label()],
                    )->all()),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('markPaid')
                    ->label('Tandai lunas manual')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Invoice $record): bool => auth()->user()?->can('markPaid', $record) ?? false)
                    ->form(self::markPaidForm())
                    ->action(function (Invoice $record, array $data): void {
                        self::markPaidRecord($record, $data);
                    }),
                Tables\Actions\Action::make('downloadPdf')
                    ->label('Unduh PDF')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (Invoice $record): string => route('super.invoices.pdf', $record))
                    ->openUrlInNewTab(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([])
            ->emptyStateHeading('Belum ada tagihan');
    }

    /**
     * @return list<Forms\Components\Component>
     */
    public static function markPaidForm(): array
    {
        return [
            Forms\Components\Textarea::make('manual_note')
                ->label('Catatan pembayaran')
                ->required()
                ->maxLength(1000)
                ->helperText('Misalnya bank, tanggal transfer, dan nomor referensi.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function markPaidRecord(Invoice $record, array $data): void
    {
        app(MarkInvoicePaid::class)->manual($record, (string) ($data['manual_note'] ?? ''));

        Notification::make()
            ->title('Invoice ditandai lunas dan langganan diperpanjang.')
            ->success()
            ->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInvoices::route('/'),
            'create' => Pages\CreateInvoice::route('/create'),
            'edit' => Pages\EditInvoice::route('/{record}/edit'),
        ];
    }
}
