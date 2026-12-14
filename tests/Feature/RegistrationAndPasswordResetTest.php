<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationAndPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $over = []): array
    {
        return $over + [
            'name' => 'Budi', 'username' => 'Budi.S', 'email' => 'budi@candramawa.co.id',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
        ];
    }

    public function test_registration_creates_pending_inactive_user_and_cannot_set_role(): void
    {
        $this->post('/register', $this->payload(['role' => 'superadmin', 'is_active' => true]))->assertRedirect('/login');

        $u = User::where('username', 'budi.s')->firstOrFail();
        $this->assertSame('user', $u->role);
        $this->assertFalse($u->is_active);
        $this->assertTrue($u->isPending());
        $this->assertGuest();
    }

    public function test_registration_requires_unique_email_and_confirmed_password(): void
    {
        User::factory()->create(['email' => 'budi@candramawa.co.id']);

        $this->post('/register', $this->payload(['password_confirmation' => 'x']))->assertSessionHasErrors(['email', 'password']);
    }

    public function test_pending_user_cannot_login_and_sees_pending_message(): void
    {
        User::factory()->pending()->create(['username' => 'budi', 'password' => 'secret123']);

        $this->post('/login', ['username' => 'budi', 'password' => 'secret123'])
            ->assertSessionHasErrors(['username' => 'Your registration is still waiting for approval by a Superadmin.']);
        $this->assertGuest();
    }

    public function test_superadmin_can_approve_and_user_can_then_login(): void
    {
        $admin = User::factory()->superadmin()->create();
        $u = User::factory()->pending()->create(['username' => 'budi', 'password' => 'secret123']);

        $this->actingAs($admin)->patch("/users/{$u->id}/approve")->assertRedirect();
        $this->assertTrue($u->fresh()->is_active);

        auth()->logout();
        $this->post('/login', ['username' => 'budi', 'password' => 'secret123'])->assertRedirect('/');
    }

    public function test_superadmin_can_reject_pending_but_not_normal_users(): void
    {
        $admin = User::factory()->superadmin()->create();
        $pending = User::factory()->pending()->create();
        $normal = User::factory()->create();

        $this->actingAs($admin)->delete("/users/{$pending->id}/reject")->assertRedirect();
        $this->assertModelMissing($pending);
        $this->delete("/users/{$normal->id}/reject")->assertNotFound();
        $this->assertModelExists($normal);
    }

    public function test_regular_user_cannot_approve(): void
    {
        $pending = User::factory()->pending()->create();

        $this->actingAs(User::factory()->create())->patch("/users/{$pending->id}/approve")->assertForbidden();
        $this->assertTrue($pending->fresh()->isPending());
    }

    public function test_reset_link_is_sent_only_to_active_accounts(): void
    {
        Notification::fake();
        $active = User::factory()->create(['email' => 'a@candramawa.co.id']);
        $pending = User::factory()->pending()->create(['email' => 'p@candramawa.co.id']);

        $this->post('/forgot-password', ['email' => 'a@candramawa.co.id'])->assertSessionHas('success');
        $this->post('/forgot-password', ['email' => 'p@candramawa.co.id'])->assertSessionHas('success');
        $this->post('/forgot-password', ['email' => 'nobody@x.test'])->assertSessionHas('success');

        Notification::assertSentTo($active, ResetPassword::class);
        Notification::assertNotSentTo($pending, ResetPassword::class);
    }

    public function test_password_can_be_reset_with_token_and_sessions_end(): void
    {
        $user = User::factory()->mustChangePassword()->create(['email' => 'a@candramawa.co.id', 'password' => 'oldpass123']);
        $token = null;
        Notification::fake();
        $this->post('/forgot-password', ['email' => 'a@candramawa.co.id']);
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->post('/reset-password', [
            'token' => $token, 'email' => 'a@candramawa.co.id',
            'password' => 'newpass123', 'password_confirmation' => 'newpass123',
        ])->assertRedirect('/login');

        $this->assertFalse($user->fresh()->must_change_password);
        $this->post('/login', ['username' => $user->username, 'password' => 'newpass123'])->assertRedirect('/');
    }

    public function test_reset_with_bad_token_fails(): void
    {
        User::factory()->create(['email' => 'a@candramawa.co.id']);

        $this->post('/reset-password', [
            'token' => 'bad', 'email' => 'a@candramawa.co.id',
            'password' => 'newpass123', 'password_confirmation' => 'newpass123',
        ])->assertSessionHasErrors('email');
    }

    public function test_auth_pages_render(): void
    {
        $this->get('/register')->assertOk();
        $this->get('/forgot-password')->assertOk();
        $this->get('/reset-password/abc?email=a@b.test')->assertOk();
    }
}
