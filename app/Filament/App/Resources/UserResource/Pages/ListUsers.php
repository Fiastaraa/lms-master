<?php

namespace App\Filament\App\Resources\UserResource\Pages;

use App\Authorization\ActorPermission;
use App\Filament\App\Pages\ImportStudents;
use App\Filament\App\Resources\UserResource;
use App\Models\Tenant;
use App\Models\User;
use App\Quota\StudentQuota;
use Filament\Actions;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    public function getSubheading(): ?string
    {
        $tenant = Filament::getTenant();
        $actor = auth()->user();

        if (! $tenant instanceof Tenant || ! $actor instanceof User) {
            return null;
        }

        if (! ActorPermission::check($actor, 'user.student.view')) {
            return null;
        }

        return app(StudentQuota::class)->usageLabel($tenant);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('importStudents')
                ->label('Impor CSV')
                ->icon('heroicon-o-arrow-up-tray')
                ->url(fn (): string => ImportStudents::getUrl())
                ->visible(fn (): bool => ActorPermission::check(auth()->user(), 'user.student.create')),
            Actions\CreateAction::make(),
        ];
    }
}
