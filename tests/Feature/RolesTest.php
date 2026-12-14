<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Notifications\NewRegistration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use RefreshDatabase;

    private function roleWith(array $permissions, string $slug = 'staff'): User
    {
        Role::create(['slug' => $slug, 'name' => ucfirst($slug), 'permissions' => $permissions, 'is_system' => false]);

        return User::factory()->create(['role' => $slug]);
    }

    public function test_built_in_roles_exist_and_superadmin_has_every_permission(): void
    {
        $this->assertEqualsCanonicalizing(['superadmin', 'user'], Role::slugs());
        $this->assertEqualsCanonicalizing(array_keys(User::PERMISSIONS), User::factory()->superadmin()->make()->permissions());
        $this->assertSame([], User::factory()->make()->permissions());
    }

    public function test_each_area_needs_its_own_permission(): void
    {
        $staff = $this->roleWith(['activity.view']);
        $this->actingAs($staff);
        $this->get('/settings/activity')->assertOk();
        $this->get('/settings/general')->assertForbidden();
        $this->get('/settings/email')->assertForbidden();
        $this->get('/users')->assertForbidden();
        $this->get('/settings/roles')->assertForbidden();
        $this->get('/settings')->assertRedirect('/settings/activity');
    }

    public function test_user_manager_role_can_manage_users_but_not_superadmins_or_bigger_roles(): void
    {
        $manager = $this->roleWith(['users.manage'], 'hr');
        Role::create(['slug' => 'power', 'name' => 'Power', 'permissions' => ['users.manage', 'settings.manage'], 'is_system' => false]);
        $boss = User::factory()->superadmin()->create();

        $this->actingAs($manager)->get('/users')->assertOk();

        // cannot hand out Superadmin or a role with more permissions than their own
        foreach (['superadmin', 'power'] as $role) {
            $this->post('/users', ['name' => 'X', 'username' => 'x'.$role, 'role' => $role, 'password' => 'secret123'])->assertSessionHasErrors('role');
        }
        $this->post('/users', ['name' => 'X', 'username' => 'xuser', 'role' => 'user', 'password' => 'secret123'])->assertSessionHasNoErrors();

        // cannot touch a Superadmin account
        $this->get("/users/{$boss->id}/edit")->assertForbidden();
        $this->put("/users/{$boss->id}", ['name' => 'B', 'username' => $boss->username, 'role' => 'user'])->assertForbidden();
        $this->put("/users/{$boss->id}/password", ['password' => 'newpass123'])->assertForbidden();
        $this->patch("/users/{$boss->id}/active")->assertForbidden();
        $this->assertTrue($boss->fresh()->isSuperadmin());
    }

    public function test_only_superadmin_manages_roles_and_system_roles_are_locked(): void
    {
        $this->actingAs($this->roleWith(['users.manage', 'settings.manage', 'activity.view']))
            ->post('/settings/roles', ['name' => 'Evil', 'permissions' => ['users.manage']])->assertForbidden();

        $this->actingAs(User::factory()->superadmin()->create());
        $this->post('/settings/roles', ['name' => 'Editor Lead', 'permissions' => ['activity.view']])->assertSessionHasNoErrors();
        $role = Role::where('name', 'Editor Lead')->firstOrFail();
        $this->assertSame('editor_lead', $role->slug);
        $this->assertSame(['activity.view'], $role->permissions);

        $this->post('/settings/roles', ['name' => 'Bad', 'permissions' => ['everything']])->assertSessionHasErrors('permissions.0');

        $this->put('/settings/roles/'.Role::where('slug', 'user')->value('id'), ['name' => 'U', 'permissions' => ['users.manage']])->assertForbidden();
        $this->delete('/settings/roles/'.Role::where('slug', 'superadmin')->value('id'))->assertForbidden();

        User::factory()->create(['role' => 'editor_lead']);
        $this->delete("/settings/roles/{$role->id}")->assertSessionHasErrors('role');
        User::where('role', 'editor_lead')->update(['role' => 'user']);
        $this->delete("/settings/roles/{$role->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($role);
    }

    public function test_registration_mail_goes_to_users_who_may_manage_users(): void
    {
        Notification::fake();
        $hr = $this->roleWith(['users.manage'], 'hr');
        $other = $this->roleWith(['activity.view'], 'auditor');

        $this->post('/register', ['name' => 'B', 'username' => 'budi', 'email' => 'b@x.test', 'password' => 'secret123', 'password_confirmation' => 'secret123']);

        Notification::assertSentTo($hr, NewRegistration::class);
        Notification::assertNotSentTo($other, NewRegistration::class);
    }
}
