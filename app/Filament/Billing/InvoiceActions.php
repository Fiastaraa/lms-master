<?php

namespace App\Filament\Billing;

use App\Billing\InvoicePdf;
use App\Billing\MarkInvoicePaid;
use App\Billing\MidtransGateway;
use App\Billing\VoidInvoice;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\User;
use Filament\Forms;
use Filament\Tables;

final class InvoiceActions
{
    /**
     * @return list<Tables\Actions\Action>
     */
    public static function table(bool $manage): array
    {
        return [
            Tables\Actions\ViewAction::make(),
            self::download(),
            self::pay(),
            self::markPaid()->visible($manage),
            self::void()->visible($manage),
        ];
    }

    public static function pay(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('pay')
            ->label('Bayar')
            ->icon('heroicon-o-credit-card')
            ->visible(function (Invoice $record): bool {
                $user = auth()->user();

                return $record->status === InvoiceStatus::Unpaid
                    && app(MidtransGateway::class)->enabled()
                    && $user instanceof User
                    && $user->can('pay', $record);
            })
            ->url(fn (Invoice $record): string => route('tenant.invoices.pay', [
                'tenant' => $record->tenant,
                'invoice' => $record,
            ]));
    }

    public static function download(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('download')
            ->label('Unduh PDF')
            ->icon('heroicon-o-arrow-down-tray')
            ->action(function (Invoice $record) {
                $bytes = app(InvoicePdf::class)->bytes($record);

                return response()->streamDownload(function () use ($bytes): void {
                    echo $bytes;
                }, $record->number.'.pdf', [
                    'Content-Type' => 'application/pdf',
                ]);
            });
    }

    public static function markPaid(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('markPaid')
            ->label('Tandai lunas')
            ->icon('heroicon-o-check-circle')
            ->visible(fn (Invoice $record): bool => $record->status === InvoiceStatus::Unpaid)
            ->form([
                Forms\Components\Textarea::make('manual_note')
                    ->label('Catatan')
                    ->required()
                    ->maxLength(1000),
            ])
            ->action(function (Invoice $record, array $data): void {
                $actor = auth()->user();

                app(MarkInvoicePaid::class)->mark(
                    $record,
                    (string) $data['manual_note'],
                    $actor instanceof User ? $actor : null,
                );
            });
    }

    public static function void(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('void')
            ->label('Batalkan')
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (Invoice $record): bool => in_array($record->status, [InvoiceStatus::Unpaid, InvoiceStatus::Draft], true))
            ->action(function (Invoice $record): void {
                app(VoidInvoice::class)->void($record);
            });
    }
}
