<?php

namespace App\Providers\Filament;

use App\Domain\Ops\Security\Filament\Login;
use App\Filament\Pages\Crm\Today;
use App\Filament\Support\InitialsAvatarProvider;
use App\Http\Middleware\EnsureMfaForSensitiveRoles;
use App\Http\Middleware\SessionIdleTimeout;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Panoul de administrare (/admin), în română.
 *
 * Grupuri de navigare (folosiți EXACT aceste nume în `$navigationGroup`, ca ordinea să rămână stabilă):
 *   Vânzări · Magazin · Catalog · Conținut · Financiar · Asistent AI · Setări · Sistem
 *
 * Securitate: 2FA (aplicație TOTP + coduri de recuperare) disponibil tuturor din „Profil” și OBLIGATORIU pentru
 * superadmin, admin și financiar (EnsureMfaForSensitiveRoles); deconectare la inactivitate; blocare progresivă la login.
 */
class AdminPanelProvider extends PanelProvider
{
    public const GROUPS = ['Vânzări', 'Magazin', 'Catalog', 'Conținut', 'Financiar', 'Asistent AI', 'Setări', 'Sistem'];

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            // Cine lucrează în vânzări pornește direct în „Astăzi”; ceilalți rămân pe panoul general.
            ->homeUrl(fn (): string => Today::canAccess() ? Today::getUrl() : Dashboard::getUrl())
            ->profile(isSimple: false)
            ->multiFactorAuthentication([
                AppAuthentication::make()
                    ->brandName('PODREG')
                    ->recoverable()
                    ->regenerableRecoveryCodes(),
            ], isRequired: true)
            // „obligatoriu” se decide per rol, nu global:
            ->multiFactorAuthenticationRequiredMiddlewareName(EnsureMfaForSensitiveRoles::class)
            ->brandName('PODREG')
            ->defaultAvatarProvider(InitialsAvatarProvider::class) // inițiale locale: fără cereri către terți (CSP)
            ->colors([
                'primary' => Color::hex('#2D6548'),
            ])
            ->navigationGroups(array_map(
                fn (string $label) => NavigationGroup::make($label)->collapsible(),
                self::GROUPS,
            ))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                SessionIdleTimeout::class,
            ]);
    }
}
