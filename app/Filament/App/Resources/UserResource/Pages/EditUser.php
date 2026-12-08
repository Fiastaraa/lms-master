<?php

namespace App\Filament\App\Resources\UserResource\Pages;

use App\Authorization\RoleName;
use App\Filament\App\Resources\UserResource;
use App\Filament\App\Resources\UserResource\ResetUserPassword;
use App\Filament\Support\FormValidation;
use App\Models\User;
use App\Users\TenantUserManager;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('resetPassword')
                ->label('Atur ulang kata sandi')
                ->icon('heroicon-o-key')
                ->modalHeading('Atur ulang kata sandi')
                ->modalDescription('Berlaku juga untuk siswa tanpa email. Email tidak dikirim.')
                ->modalSubmitActionLabel('Simpan kata sandi')
                ->visible(fn (): bool => auth()->user()?->can('resetPassword', $this->getRecord()) ?? false)
                ->form(ResetUserPassword::schema())
                ->successNotification(null)
                ->action(function (array $data): void {
                    $record = $this->getRecord();

                    if ($record instanceof User) {
                        ResetUserPassword::apply($record, $data);
                    }
                }),
            Actions\DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        if (! $record instanceof User) {
            return $data;
        }

        $role = $record->roleName();
        $data['account_kind'] = $role === RoleName::Siswa ? 'siswa' : 'staf';
        $data['role'] = $role?->value;
        $data['mentor_ids'] = $record->mentors()
            ->withoutGlobalScope('tenant')
            ->pluck('users.id')
            ->all();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $actor = auth()->user();

        if (! $record instanceof User || ! $actor instanceof User) {
            return $record;
        }

        return FormValidation::pass(
            fn () => app(TenantUserManager::class)->update($actor, $record, $data)->user,
        );
    }
}
