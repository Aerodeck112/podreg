<?php

namespace Tests\Feature\Ops;

use App\Domain\Ops\Security\Audit;
use App\Domain\Ops\Security\Filament\Login;
use App\Domain\Ops\Security\LoginThrottle;
use App\Domain\Ops\Security\OpsAccess;
use App\Domain\Ops\Security\Reauth;
use App\Enums\Role;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SessionIdleTimeout;
use App\Models\AuditLog;
use App\Models\User;
use App\Providers\OpsServiceProvider;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use OpsTestHelpers, RefreshDatabase;

    public function test_security_headers_are_sent(): void
    {
        $r = $this->get('/admin/login');
        $r->assertOk();
        $r->assertHeader('X-Content-Type-Options', 'nosniff');
        $r->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $r->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $csp = (string) $r->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertFalse($r->headers->has('Strict-Transport-Security'), 'HSTS doar pe HTTPS în producție');
        $this->assertStringContainsString('noindex', (string) $r->headers->get('X-Robots-Tag'));
    }

    public function test_hsts_only_on_https_in_production_and_public_csp_has_no_unsafe_eval(): void
    {
        $this->app['env'] = 'production';
        config(['ops.install.enforce' => false]);
        $r = $this->get('https://localhost/ops/health');
        $this->assertStringContainsString('max-age=', (string) $r->headers->get('Strict-Transport-Security'));
        $r = $this->get('http://localhost/ops/health');
        $this->assertFalse($r->headers->has('Strict-Transport-Security'));
        $this->app['env'] = 'testing';

        $mw = new SecurityHeaders;
        $public = $mw->csp(Request::create('/contact/'));
        $admin = $mw->csp(Request::create('/admin/login'));
        $this->assertStringNotContainsString('unsafe-eval', $public);
        $this->assertStringContainsString('unsafe-eval', $admin);
    }

    public function test_session_cookie_is_hardened(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertContains(config('session.same_site'), ['lax', 'strict']);
    }

    /** Drepturile de operare vin din harta de abilități a rolurilor, enumerate explicit; matricea nu s-a schimbat. */
    public function test_ops_areas_follow_the_role_ability_map_with_unchanged_rights(): void
    {
        $expected = [
            'update' => ['superadmin', 'admin'], 'backup' => ['superadmin', 'admin'], 'backup_download' => ['superadmin'],
            'audit' => ['superadmin', 'admin'], 'system' => ['superadmin', 'admin'],
        ];
        $this->assertSame(array_keys($expected), OpsAccess::AREAS);
        foreach (Role::cases() as $role) {
            $user = $this->user($role);
            foreach ($expected as $area => $roles) {
                $allowed = in_array($role->value, $roles, true);
                $this->assertSame($allowed, $role->can('ops.'.$area), "{$role->value} / ops.{$area}");
                $this->assertSame($allowed, OpsAccess::can($area, $user), "OpsAccess {$role->value} / {$area}");
                $this->assertSame($allowed, Gate::forUser($user)->allows('ops.'.$area), "Gate {$role->value} / ops.{$area}");
            }
        }
        $inactive = $this->user(Role::Superadmin, extra: ['is_active' => false]);
        $this->assertFalse(OpsAccess::can('system', $inactive));
        $this->assertFalse(OpsAccess::can('necunoscut', $this->user(Role::Superadmin)));
    }

    /** Linkurile private cu token (ofertă, comandă, reluare) au limitatorul comun pe IP și pe token. */
    public function test_public_token_routes_use_the_private_token_limiter(): void
    {
        $seen = 0;
        foreach (app('router')->getRoutes() as $route) {
            if (! in_array('token', $route->parameterNames(), true) || str_starts_with($route->uri(), 'admin') || str_starts_with($route->uri(), 'ops')) {
                continue;
            }
            if (! preg_match('#(^|/)(oferta|comanda|tiny-house-22/reluare)/#', $route->uri())) {
                continue;
            }
            $seen++;
            $this->assertContains('throttle:private-token', $route->gatherMiddleware(), 'fără throttle:private-token: '.$route->uri());
        }
        $this->assertGreaterThanOrEqual(7, $seen);

        config(['ops.security.rate_limits.private_token_per_minute' => 3]);
        (new OpsServiceProvider($this->app))->boot();
        $codes = [];
        for ($i = 0; $i < 5; $i++) {
            $codes[] = $this->get('/oferta/'.str_repeat('a', 40).$i)->getStatusCode(); // tokenuri diferite, același IP
        }
        $this->assertSame([404, 404, 404, 429, 429], $codes);
    }

    public function test_named_rate_limiters_exist(): void
    {
        foreach (['login', 'public-forms', 'api-quote', 'private-token', 'web-cron'] as $name) {
            $this->assertNotNull(RateLimiter::limiter($name), "lipsește limiter-ul {$name}");
        }
    }

    public function test_sensitive_roles_must_set_up_two_factor_before_using_the_panel(): void
    {
        foreach ([Role::Superadmin, Role::Admin, Role::Finance] as $role) {
            $this->actingAs($this->user($role));
            $this->get('/admin')->assertRedirect(Filament::getPanel('admin')->getSetUpRequiredMultiFactorAuthenticationUrl());
        }
        // pagina de configurare este accesibilă
        $this->get(Filament::getPanel('admin')->getSetUpRequiredMultiFactorAuthenticationUrl())->assertOk();

        // cu 2FA configurat intră
        $this->actingAs($this->user(Role::Admin, twoFactor: true));
        $this->get('/admin')->assertOk();

        // rolurile fără acces sensibil nu sunt forțate
        $this->actingAs($this->user(Role::Editor));
        $this->get('/admin')->assertOk();
    }

    public function test_inactive_user_cannot_access_panel(): void
    {
        $this->actingAs($this->user(Role::Sales, false, ['is_active' => false]));
        $this->get('/admin')->assertForbidden();
    }

    public function test_progressive_lockout(): void
    {
        $t = new LoginThrottle([3 => 60, 5 => 600]);
        $this->assertSame(0, $t->hit('a@example.test', '1.1.1.1'));
        $this->assertSame(0, $t->hit('a@example.test', '1.1.1.1'));
        $this->assertSame(60, $t->hit('a@example.test', '1.1.1.1'));
        $this->assertGreaterThan(0, $t->lockedForSeconds('A@example.test ', '1.1.1.1'));
        $this->assertSame(0, $t->lockedForSeconds('b@example.test', '1.1.1.1'), 'alt cont, același IP: neblocat');
        $t->hit('a@example.test', '1.1.1.1');
        $this->assertSame(600, $t->hit('a@example.test', '1.1.1.1'), 'blocarea crește');
        // alt IP pe același cont: prag dublu, deci după 6 eșecuri totale e deja blocat
        $this->assertGreaterThan(0, $t->hit('a@example.test', '2.2.2.2'));
        $t->clear('a@example.test', '1.1.1.1');
        $this->assertSame(0, $t->lockedForSeconds('a@example.test', '1.1.1.1'));
    }

    public function test_failed_and_successful_logins_are_audited_and_throttled(): void
    {
        $user = $this->user(Role::Sales);
        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse(auth()->attempt(['email' => $user->email, 'password' => 'gresit']));
        }
        $this->assertSame(5, AuditLog::where('action', 'auth.failed')->count());
        $this->assertGreaterThan(0, app(LoginThrottle::class)->lockedForSeconds($user->email, request()->ip()));
        $log = AuditLog::where('action', 'auth.failed')->latest('id')->first();
        $this->assertSame($user->email, $log->after['email']);
        $this->assertArrayNotHasKey('password', $log->after);

        $this->assertTrue(auth()->attempt(['email' => $user->email, 'password' => 'password']));
        $this->assertSame(1, AuditLog::where('action', 'auth.login')->where('user_id', $user->id)->count());
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertSame(0, app(LoginThrottle::class)->lockedForSeconds($user->email, request()->ip()), 'autentificarea reușită resetează contorul');
    }

    public function test_login_page_refuses_while_locked_out(): void
    {
        $user = $this->user(Role::Editor);
        $throttle = app(LoginThrottle::class);
        for ($i = 0; $i < 5; $i++) {
            $throttle->hit($user->email, '127.0.0.1');
        }
        Livewire::test(Login::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasErrors(['data.email']);
        $this->assertGuest();
    }

    public function test_audit_redacts_secrets(): void
    {
        $log = Audit::log('test.action', null, ['password' => 'x', 'nested' => ['token' => 'y', 'ok' => 1]], ['two_factor_secret' => 'z']);
        $this->assertSame('[ascuns]', $log->before['password']);
        $this->assertSame('[ascuns]', $log->before['nested']['token']);
        $this->assertSame(1, $log->before['nested']['ok']);
        $this->assertSame('[ascuns]', $log->after['two_factor_secret']);
    }

    public function test_reauthentication_helper(): void
    {
        $this->actingAs($this->user(Role::Admin, true));
        Reauth::forget();
        $this->assertFalse(Reauth::isFresh());
        try {
            Reauth::ensure('gresit');
            $this->fail('Parola greșită trebuia refuzată.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey(Reauth::FIELD, $e->errors());
        }
        $this->assertSame(1, AuditLog::where('action', 'auth.reauth_failed')->count());
        Reauth::ensure('password');
        $this->assertTrue(Reauth::isFresh());
        Reauth::ensure(null); // proaspăt: nu mai cere parola

        $this->travel((int) config('ops.security.reauth_minutes') + 1)->minutes();
        $this->assertFalse(Reauth::isFresh(), 'confirmarea expiră');
    }

    public function test_idle_session_is_logged_out(): void
    {
        config(['ops.security.idle_timeout_minutes' => 30]);
        $user = $this->user(Role::Editor);
        $this->actingAs($user)->withSession([SessionIdleTimeout::KEY => time() - 31 * 60]);
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->assertGuest();
        $this->assertSame(1, AuditLog::where('action', 'auth.idle_logout')->count());

        $this->actingAs($user)->withSession([SessionIdleTimeout::KEY => time() - 60]);
        $this->get('/admin')->assertOk();
    }

    public function test_user_model_stores_two_factor_secret_encrypted(): void
    {
        $user = $this->user(Role::Admin);
        $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
        $raw = \DB::table('users')->where('id', $user->id)->value('two_factor_secret');
        $this->assertNotSame('JBSWY3DPEHPK3PXP', $raw);
        $this->assertSame('JBSWY3DPEHPK3PXP', $user->fresh()->getAppAuthenticationSecret());
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $user->saveAppAuthenticationSecret(null);
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->assertInstanceOf(User::class, $user);
    }

    public function test_application_refuses_requests_until_installed_when_enforced(): void
    {
        config(['ops.install.enforce' => true, 'ops.install.lock_file' => sys_get_temp_dir().'/podreg-no-such-lock']);
        $this->get('/admin/login')->assertStatus(503);
        config(['ops.install.enforce' => false]);
        $this->get('/admin/login')->assertOk();
    }
}
