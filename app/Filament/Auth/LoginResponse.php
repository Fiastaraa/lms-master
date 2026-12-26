<?php

namespace App\Filament\Auth;

use App\Auth\PanelSession;
use App\Models\User;
use App\Support\PostLoginRedirect;
use Filament\Http\Responses\Auth\Contracts\LoginResponse as Responsable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Livewire\Features\SupportRedirects\Redirector;

class LoginResponse implements Responsable
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        $user = Auth::guard(PanelSession::SUPER_GUARD)->user();
        $fallback = url('/super');

        if (! $user instanceof User) {
            return redirect()->to($fallback);
        }

        return redirect()->to(app(PostLoginRedirect::class)->urlAfterSuperLogin($user));
    }
}
