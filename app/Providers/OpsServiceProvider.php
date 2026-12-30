<?php

namespace App\Providers;

use App\Domain\Ops\Security\Audit;
use App\Domain\Ops\Security\LoginThrottle;
use App\Domain\Ops\Security\Reauth;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ServePublicStorage;
use App\Http\Middleware\SessionIdleTimeout;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Operare și securitate: limitări de rată numite, audit pentru autentificări, antete, sesiuni.
 *
 * RateLimiter-e disponibile pentru toate modulele (middleware `throttle:<nume>`):
 *   login          — autentificare (e-mail + IP)
 *   public-forms   — formulare publice (contact, configurator, checkout): pe IP, pe minut și pe oră
 *   api-quote      — calcule de preț cerute de browser
 *   private-token  — linkuri private cu token (oferte, comenzi, dovezi de plată): pe IP și pe token
 */
class OpsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if ($public = config('ops.public_path')) {
            $this->app->usePublicPath((string) $public); // varianta public_html (și pentru artisan/cron)
        }
        $this->app->singleton(LoginThrottle::class, fn () => new LoginThrottle);
    }

    public function boot(): void
    {
        PreventRequestsDuringMaintenance::except(['ops/update/finalize']);
        $this->hardenSession();
        $this->registerRateLimiters();
        $this->registerAuthAudit();

        if (! $this->app->runningInConsole() || $this->app->runningUnitTests()) {
            /** @var \Illuminate\Foundation\Http\Kernel $kernel */
            $kernel = $this->app->make(Kernel::class);
            $kernel->prependMiddleware(EnsureInstalled::class);
            $kernel->pushMiddleware(SecurityHeaders::class);
            $kernel->pushMiddleware(ServePublicStorage::class);
        }
    }

    private function hardenSession(): void
    {
        config(['session.http_only' => true]);
        if (! in_array(config('session.same_site'), ['lax', 'strict'], true)) {
            config(['session.same_site' => 'lax']);
        }
        // Cookie „secure” implicit când aplicația rulează pe https (cPanel cu AutoSSL).
        if (config('session.secure') === null && str_starts_with((string) config('app.url'), 'https://')) {
            config(['session.secure' => true]);
        }
    }

    private function registerRateLimiters(): void
    {
        $limits = (array) config('ops.security.rate_limits', []);
        $tooMany = fn (string $message) => fn (Request $request, array $headers) => response()->json(['message' => __($message)], 429, $headers);

        RateLimiter::for('login', function (Request $request) {
            $email = mb_strtolower((string) ($request->input('email') ?? $request->input('data.email') ?? ''));

            return [
                Limit::perMinute((int) config('ops.security.login.per_minute', 5))->by('login:'.sha1($email.'|'.$request->ip())),
                Limit::perMinute(30)->by('login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('public-forms', fn (Request $request) => [
            Limit::perMinute((int) ($limits['public_forms_per_minute'] ?? 6))->by('pf-m:'.$request->ip())
                ->response($tooMany('Prea multe cereri. Te rugăm să încerci din nou peste un minut.')),
            Limit::perHour((int) ($limits['public_forms_per_hour'] ?? 30))->by('pf-h:'.$request->ip())
                ->response($tooMany('Prea multe cereri. Te rugăm să încerci mai târziu sau să ne suni.')),
        ]);

        RateLimiter::for('api-quote', fn (Request $request) => Limit::perMinute((int) ($limits['api_quote_per_minute'] ?? 30))
            ->by('quote:'.$request->ip()));

        RateLimiter::for('private-token', function (Request $request) use ($limits) {
            $token = (string) ($request->route('token') ?? $request->input('token') ?? '');
            $max = (int) ($limits['private_token_per_minute'] ?? 20);

            return [
                Limit::perMinute($max)->by('pt-ip:'.$request->ip()),
                Limit::perMinute($max)->by('pt-tk:'.sha1($token)),
            ];
        });

        RateLimiter::for('web-cron', fn (Request $request) => Limit::perMinute(2)->by('web-cron:'.$request->ip()));
        RateLimiter::for('ops-health', fn (Request $request) => Limit::perMinute(30)->by('ops-health:'.$request->ip()));
    }

    private function registerAuthAudit(): void
    {
        Event::listen(function (Login $event): void {
            $user = $event->user;
            app(LoginThrottle::class)->clear((string) ($user->email ?? ''), request()->ip());
            if (method_exists($user, 'forceFill')) {
                $user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
            if (! app()->runningInConsole() || app()->runningUnitTests()) {
                try {
                    Reauth::markFresh(); // tocmai și-a introdus parola
                    session([SessionIdleTimeout::KEY => time()]);
                } catch (\Throwable) {
                    // fără sesiune (ex. autentificare programatică) — nimic de marcat
                }
            }
            Audit::log('auth.login', $user instanceof Model ? $user : null, null, ['guard' => $event->guard], $user->getAuthIdentifier());
        });

        Event::listen(function (Failed $event): void {
            $email = (string) ($event->credentials['email'] ?? '');
            $lock = $email !== '' ? app(LoginThrottle::class)->hit($email, request()->ip()) : 0;
            Audit::log('auth.failed', null, null, [
                'email' => mb_substr($email, 0, 190),
                'known_user' => $event->user !== null,
                'locked_seconds' => $lock,
            ], $event->user?->getAuthIdentifier());
        });

        Event::listen(function (Logout $event): void {
            if ($event->user) {
                Audit::log('auth.logout', null, null, null, $event->user->getAuthIdentifier());
            }
        });

        Event::listen(function (Lockout $event): void {
            Audit::log('auth.lockout', null, null, ['email' => mb_substr((string) $event->request->input('email'), 0, 190)]);
        });

        Event::listen(function (PasswordReset $event): void {
            Audit::log('auth.password_reset', null, null, null, $event->user->getAuthIdentifier());
        });
    }
}
