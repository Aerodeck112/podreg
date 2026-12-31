<?php

namespace Tests\Feature\Cms;

use App\Domain\Cms\RedirectValidator;
use App\Filament\Resources\Cms\Redirects\Pages\ManageRedirects;
use App\Models\Redirect;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class RedirectTest extends CmsTestCase
{
    public function test_redirects_are_stored_without_chains(): void
    {
        $v = app(RedirectValidator::class);
        $this->actingAs($this->editor);
        $v->save(['from_path' => 'a', 'to_path' => '/b/', 'status' => 301]);
        $this->assertSame('/a', Redirect::first()->from_path);

        // B → C while A → B exists: A is re-pointed to C (no A→B→C chain)
        $v->save(['from_path' => '/b/', 'to_path' => '/c/', 'status' => 301]);
        $this->assertSame('/c/', Redirect::where('from_path', '/a')->value('to_path'));

        // new redirect whose target is itself redirected: stored with the final target
        $d = $v->save(['from_path' => '/d/', 'to_path' => '/a/', 'status' => 301]);
        $this->assertSame('/c/', $d->to_path);

        foreach (Redirect::all() as $r) {
            $this->assertFalse(Redirect::all()->contains(fn ($o) => RedirectValidator::key($o->from_path) === RedirectValidator::key($r->to_path)), "chain at {$r->from_path}");
        }
        $this->assertSame(['matched' => true, 'status' => 301, 'target' => '/c/', 'hops' => 1, 'loop' => false], $v->resolve('/a/'));
        $this->assertSame(1, $v->resolve('https://podreg.ro/d?utm=1')['hops']);
        $this->assertFalse($v->resolve('/nimic/')['matched']);
    }

    /** QA m15: un rând 302 se servește ca 302, iar șirul de interogare ajunge la țintă. */
    public function test_temporary_redirect_keeps_its_status_and_the_query_string(): void
    {
        Redirect::create(['from_path' => '/promo-veche', 'to_path' => '/contact/', 'status' => 302, 'is_active' => true]);
        Redirect::create(['from_path' => '/mutat', 'to_path' => '/contact/', 'status' => 301, 'is_active' => true]);
        $base = rtrim((string) config('app.url'), '/');

        $res = $this->get($base.'/promo-veche/?utm_source=x&a=1')->assertStatus(302);
        $this->assertSame('/contact/?a=1&utm_source=x', $res->headers->get('Location'));
        $res = $this->get($base.'/mutat/')->assertStatus(301);
        $this->assertSame('/contact/', $res->headers->get('Location'));
    }

    public function test_loops_and_invalid_input_are_rejected(): void
    {
        $v = app(RedirectValidator::class);
        $this->actingAs($this->editor);
        $v->save(['from_path' => '/a/', 'to_path' => '/b/', 'status' => 301]);

        foreach ([
            ['from_path' => '/x/', 'to_path' => '/x', 'status' => 301],            // self loop (trailing slash ignored)
            ['from_path' => '/b/', 'to_path' => '/a/', 'status' => 301],           // A→B, B→A
            ['from_path' => '/a', 'to_path' => '/z/', 'status' => 301],            // duplicate source
            ['from_path' => '/y/', 'to_path' => null, 'status' => 301],            // 301 without target
            ['from_path' => '/y/', 'to_path' => '/z/', 'status' => 302],           // only 301 / 410
            ['from_path' => '/', 'to_path' => '/z/', 'status' => 301],             // home page
            ['from_path' => '/admin/login', 'to_path' => '/z/', 'status' => 301],  // admin
            ['from_path' => '/y/', 'to_path' => 'javascript:alert(1)', 'status' => 301],
        ] as $bad) {
            try {
                $v->save($bad);
                $this->fail('expected rejection: '.json_encode($bad));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(1, Redirect::count());
    }

    public function test_gone_410_has_no_target_and_propagates_to_redirects_pointing_at_it(): void
    {
        $v = app(RedirectValidator::class);
        $this->actingAs($this->editor);
        $v->save(['from_path' => '/vechi/', 'to_path' => '/mutat/', 'status' => 301]);
        $gone = $v->save(['from_path' => '/mutat/', 'to_path' => '/ignorat/', 'status' => 410]);
        $this->assertNull($gone->to_path);
        $this->assertSame(410, (int) Redirect::where('from_path', '/vechi/')->value('status'));
        $this->assertSame(410, $v->resolve('/vechi')['status']);

        $this->expectException(ValidationException::class);
        $v->save(['from_path' => '/altul/', 'to_path' => '/mutat/', 'status' => 301]);
    }

    public function test_editor_manages_redirects_in_the_admin_and_translator_cannot(): void
    {
        $this->actingAs($this->editor);
        Livewire::test(ManageRedirects::class)
            ->callAction('create', ['from_path' => '/pagina-veche/', 'to_path' => '/pagina-noua/', 'status' => 301])
            ->assertHasNoActionErrors();
        $this->assertSame('/pagina-noua/', Redirect::where('from_path', '/pagina-veche/')->value('to_path'));

        Livewire::test(ManageRedirects::class)
            ->callAction('create', ['from_path' => '/pagina-noua/', 'to_path' => '/pagina-veche/', 'status' => 301])
            ->assertHasActionErrors(['to_path']);
        $this->assertSame(1, Redirect::count());

        Livewire::test(ManageRedirects::class)->callAction('test', ['path' => '/pagina-veche'])->assertNotified('301 → /pagina-noua/');

        $this->actingAs($this->translator);
        Livewire::test(ManageRedirects::class)->assertActionHidden('create')
            ->assertTableActionHidden('edit', Redirect::first())->assertTableActionHidden('delete', Redirect::first());
    }

    /** QA m14: front controllerul în URL nu dă o a doua adresă pentru aceeași pagină. */
    public function test_index_php_in_the_path_redirects_permanently_to_the_clean_url(): void
    {
        $this->get('/index.php/contact/?utm_source=x')->assertStatus(301)->assertRedirect('/contact/?utm_source=x');
        $this->get('/index.php/')->assertStatus(301)->assertRedirect('/');
        $this->get('/index.php')->assertStatus(301)->assertRedirect('/');
    }
}
