<?php

namespace App\Filament\App\Resources\UserResource\Pages;

use App\Filament\App\Resources\UserResource;
use App\Filament\Support\FormValidation;
use App\Models\Tenant;
use App\Models\User;
use App\Users\TenantUserManager;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    public ?string $plainPassword = null;

    public bool $invitationSent = false;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $tenant = Filament::getTenant();
        $actor = auth()->user();

        if (! $tenant instanceof Tenant || ! $actor instanceof User) {
            throw new \RuntimeException('Tenant tidak aktif.');
        }

        $result = FormValidation::pass(
            fn () => app(TenantUserManager::class)->create($actor, $tenant, $data),
        );
        $this->plainPassword = $result->plainPassword;
        $this->invitationSent = $result->invitationSent;

        return $result->user;
    }

    protected function getCreatedNotification(): ?Notification
    {
        $notification = Notification::make()
            ->success()
            ->title('Pengguna disimpan.');

        if ($this->invitationSent) {
            $notification->body('Undangan untuk mengatur kata sandi sudah dikirim ke email.');
        }

        if (filled($this->plainPassword)) {
            $notification
                ->title('Pengguna disimpan. Simpan kata sandi ini.')
                ->body('Kata sandi awal: '.$this->plainPassword.'. Kata sandi ini hanya ditampilkan sekali.')
                ->persistent();
        }

        return $notification;
    }
}
