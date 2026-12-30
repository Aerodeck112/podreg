<?php

namespace App\Domain\Ops\Security\Filament;

use App\Domain\Ops\Security\LoginThrottle;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Exposed;

/** Pagina de autentificare a panoului, cu blocare progresivă (peste limita standard Filament de 5 încercări/minut). */
class Login extends BaseLogin
{
    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        if (! $this->isSubmittingMultiFactorChallenge()) {
            $email = (string) ($this->data['email'] ?? '');
            $seconds = app(LoginThrottle::class)->lockedForSeconds($email, request()->ip());
            if ($email !== '' && $seconds > 0) {
                throw ValidationException::withMessages([
                    'data.email' => __('Prea multe încercări nereușite. Încearcă din nou peste :min minute.', ['min' => (int) ceil($seconds / 60)]),
                ]);
            }
        }

        return parent::authenticate();
    }
}
