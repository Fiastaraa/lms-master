<?php

namespace App\Filament\Super\Widgets;

use App\Authorization\ActorPermission;
use App\Dashboards\AdminMetrics;
use App\Filament\Super\Resources\TenantResource;
use App\Models\Tenant;
use App\Models\User;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Daftar tenant yang mendekati jatuh tempo langganan atau akhir masa tenggang.
 */
class ExpiringTenantsWidget extends BaseWidget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Tenant Mendekati Jatuh Tempo / Akhir Tenggang';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ActorPermission::check($user, 'dashboard.platform');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => app(AdminMetrics::class)
                ->attentionTenantsQuery()
                ->with('plan:id,name')
                ->orderByRaw('COALESCE(grace_ends_at, subscription_ends_at) ASC'))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Tenant')
                    ->searchable(),

                Tables\Columns\TextColumn::make('plan.name')
                    ->label('Paket')
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('subscription_ends_at')
                    ->label('Jatuh Tempo')
                    ->date('d M Y')
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('grace_ends_at')
                    ->label('Akhir Tenggang')
                    ->date('d M Y')
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('attention_state')
                    ->label('Status Tenggang')
                    ->badge()
                    ->state(function (Tenant $record): string {
                        if ($record->grace_ends_at !== null && $record->grace_ends_at->toDateString() < today()->toDateString()) {
                            return 'Tenggang Lewat';
                        }

                        if ($record->grace_ends_at !== null) {
                            return 'Masa Tenggang';
                        }

                        return 'Segera Berakhir';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Tenggang Lewat' => 'danger',
                        'Masa Tenggang' => 'warning',
                        default => 'info',
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('manage')
                    ->label('Kelola')
                    ->url(fn (Tenant $record): string => TenantResource::getUrl('edit', ['record' => $record])),
            ])
            ->paginated([10, 25])
            ->emptyStateHeading('Semua langganan aman')
            ->emptyStateDescription('Tidak ada tenant yang mendekati jatuh tempo atau akhir masa tenggang dalam 7 hari ke depan.');
    }
}
