<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperadminTwoFactorRequiredTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = ['app_name' => 'X', 'timezone' => 'Asia/Jakarta', 'allow_registration' => true];

    private function withTwoFactor(User $user): User
    {
        $user->forceFill(['two_factor_secret' => 'GEZDGNBVGY3TQOJQ', 'two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    public function test_off_by_default(): void
    {
        $this->actingAs(User::factory()->superadmin()->create())->get('/')->assertOk();
    }

    public function test_superadmin_without_2fa_is_sent_to_profile(): void
    {
        Settings::set('require_2fa_superadmin', '1');
        $admin = User::factory()->superadmin()->create();

        $this->actingAs($admin)->get('/')->assertRedirect('/profile');
        $this->actingAs($admin)->get('/profile')->assertOk();

        $this->actingAs($this->withTwoFactor($admin))->get('/')->assertOk();
    }

    public function test_regular_users_are_not_affected(): void
    {
        Settings::set('require_2fa_superadmin', '1');

        $this->actingAs(User::factory()->create())->get('/')->assertOk();
    }

    public function test_cannot_enable_without_own_2fa_but_can_with_it(): void
    {
        $admin = User::factory()->superadmin()->create();

        $this->actingAs($admin)->post('/settings/general', self::BASE + ['require_2fa_superadmin' => true])->assertSessionHasErrors('require_2fa_superadmin');
        $this->assertFalse(Settings::bool('require_2fa_superadmin'));

        $this->withTwoFactor($admin);
        $this->actingAs($admin)->post('/settings/general', self::BASE + ['require_2fa_superadmin' => true])->assertSessionHasNoErrors();
        $this->assertTrue(Settings::bool('require_2fa_superadmin'));
    }

    public function test_superadmin_cannot_turn_2fa_off_while_required(): void
    {
        Settings::set('require_2fa_superadmin', '1');
        $admin = $this->withTwoFactor(User::factory()->superadmin()->create());

        $this->actingAs($admin)->delete('/profile/two-factor', ['current_password' => 'password'])->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->hasTwoFactor());
    }
}
