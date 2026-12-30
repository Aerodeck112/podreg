<?php

namespace Tests\Feature\Ops;

use App\Domain\Ops\Security\Reauth;
use App\Enums\Role;
use App\Filament\Resources\Ops\AuditLogs\AuditLogResource;
use App\Filament\Resources\Ops\Users\Pages\CreateUser;
use App\Filament\Resources\Ops\Users\Pages\EditUser;
use App\Filament\Resources\Ops\Users\Pages\ListUsers;
use App\Filament\Resources\Ops\Users\UserResource;
use App\Models\AuditLog;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class UsersResourceTest extends TestCase
{
    use OpsTestHelpers, RefreshDatabase;

    public function test_only_user_managers_reach_the_resource(): void
    {
        foreach ([Role::Sales, Role::Finance, Role::Editor, Role::Translator] as $role) {
            $this->actingAs($this->user($role, true));
            $this->assertFalse(UserResource::canAccess());
            $this->get('/admin/utilizatori')->assertForbidden();
            $this->get('/admin/jurnal-audit')->assertForbidden();
            $this->get('/admin/actualizari')->assertForbidden();
            $this->get('/admin/backup')->assertForbidden();
            $this->get('/admin/stare-sistem')->assertForbidden();
        }
        $this->actingAs($this->user(Role::Admin, true));
        $this->get('/admin/utilizatori')->assertOk();
        $this->get('/admin/jurnal-audit')->assertOk();
        $this->get('/admin/actualizari')->assertOk();
        $this->get('/admin/backup')->assertOk();
        $this->get('/admin/stare-sistem')->assertOk();
    }

    public function test_admin_cannot_create_or_promote_superadmin(): void
    {
        $this->actingAs($this->user(Role::Admin, true));
        Reauth::markFresh();
        $this->assertArrayNotHasKey('superadmin', UserResource::assignableRoles());

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Rău', 'email' => 'rau@example.test', 'role' => 'superadmin', 'password' => 'Trei-Brazi-Verzi-2027'])
            ->call('create')
            ->assertHasErrors();
        $this->assertDatabaseMissing('users', ['email' => 'rau@example.test']);

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Vânzător Nou', 'email' => 'Nou@Example.test', 'role' => 'sales', 'password' => 'Trei-Brazi-Verzi-2027'])
            ->call('create')
            ->assertHasNoErrors();
        $created = User::where('email', 'nou@example.test')->firstOrFail();
        $this->assertSame(Role::Sales, $created->role);
        $this->assertTrue(Hash::check('Trei-Brazi-Verzi-2027', $created->password));
        $this->assertSame(1, AuditLog::where('action', 'user.created')->count());
    }

    public function test_weak_password_is_rejected(): void
    {
        $this->actingAs($this->user(Role::Admin, true));
        Reauth::markFresh();
        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'X Y', 'email' => 'x@example.test', 'role' => 'sales', 'password' => 'scurt1'])
            ->call('create')
            ->assertHasErrors(['data.password']);
    }

    public function test_admin_cannot_edit_superadmin_but_superadmin_can(): void
    {
        $super = $this->user(Role::Superadmin, true);
        $admin = $this->user(Role::Admin, true);

        $this->actingAs($admin);
        $this->assertFalse(UserResource::canEdit($super));
        $this->get(UserResource::getUrl('edit', ['record' => $super]))->assertForbidden();

        $this->actingAs($super);
        $this->assertTrue(UserResource::canEdit($admin));
        $this->assertArrayHasKey('superadmin', UserResource::assignableRoles());
    }

    public function test_sensitive_edit_requires_password_confirmation_and_is_audited(): void
    {
        $admin = $this->user(Role::Admin, true);
        $target = $this->user(Role::Sales);
        $this->actingAs($admin);
        Reauth::forget();

        Livewire::test(EditUser::class, ['record' => $target->getKey()])
            ->fillForm(['role' => 'finance', Reauth::FIELD => 'gresit'])
            ->call('save')
            ->assertHasErrors(['data.'.Reauth::FIELD]);
        $this->assertSame(Role::Sales, $target->fresh()->role);

        Livewire::test(EditUser::class, ['record' => $target->getKey()])
            ->fillForm(['role' => 'finance', Reauth::FIELD => 'password'])
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame(Role::Finance, $target->fresh()->role);
        $log = AuditLog::where('action', 'user.role_changed')->firstOrFail();
        $this->assertSame('sales', $log->before['role']);
        $this->assertSame('finance', $log->after['role']);
    }

    public function test_user_cannot_change_own_role_or_deactivate_or_delete_self(): void
    {
        $admin = $this->user(Role::Admin, true);
        $this->actingAs($admin);
        Reauth::markFresh();

        Livewire::test(EditUser::class, ['record' => $admin->getKey()])
            ->fillForm(['name' => 'Alt Nume'])
            ->set('data.role', 'superadmin')
            ->set('data.is_active', false)
            ->call('save');
        $fresh = $admin->fresh();
        $this->assertSame(Role::Admin, $fresh->role);
        $this->assertTrue($fresh->is_active);

        $this->assertFalse(UserResource::canDelete($admin));
        $this->assertFalse(UserResource::canDelete($this->user(Role::Sales)));
        $this->assertFalse(UserResource::canDeleteAny());

        Livewire::test(ListUsers::class)->assertTableActionHidden('toggleActive', $admin);
    }

    public function test_deactivation_instead_of_deletion(): void
    {
        $admin = $this->user(Role::Admin, true);
        $target = $this->user(Role::Sales);
        $this->actingAs($admin);
        Reauth::markFresh();

        Livewire::test(ListUsers::class)->callTableAction('toggleActive', $target)->assertHasNoTableActionErrors();
        $this->assertFalse($target->fresh()->is_active);
        $this->assertDatabaseHas('users', ['id' => $target->id]);
        $this->assertSame(1, AuditLog::where('action', 'user.deactivated')->count());
        $this->assertFalse($target->fresh()->canAccessPanel(Filament::getPanel('admin')));
    }

    public function test_audit_log_is_read_only(): void
    {
        $this->actingAs($this->user(Role::Superadmin, true));
        $log = AuditLog::create(['action' => 'x.y', 'created_at' => now()]);
        $this->assertFalse(AuditLogResource::canCreate());
        $this->assertFalse(AuditLogResource::canEdit($log));
        $this->assertFalse(AuditLogResource::canDelete($log));
        $this->assertTrue(AuditLogResource::canAccess());
    }
}
