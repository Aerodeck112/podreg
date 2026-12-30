<?php

namespace App\Domain\Ops\Security;

use Filament\Actions\Action;

/**
 * Trait reutilizabil pentru pagini/componente Livewire și resurse Filament cu acțiuni sensibile.
 *
 *   use RequiresReauthentication;
 *   ...
 *   $this->reauthAction(Action::make('descarca')->action(...))   // acțiune Filament protejată
 *   $this->ensureReauthenticated($parola)                          // verificare manuală
 */
trait RequiresReauthentication
{
    protected function reauthAction(Action $action, array $schema = [], ?string $context = null): Action
    {
        return Reauth::protect($action, $schema, $context ?? static::class);
    }

    protected function ensureReauthenticated(?string $password = null): void
    {
        Reauth::ensure($password, static::class);
    }

    protected function isReauthenticated(): bool
    {
        return Reauth::isFresh();
    }
}
