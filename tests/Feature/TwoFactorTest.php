<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    public function test_totp_matches_the_rfc_6238_test_vector(): void
    {
        // RFC 6238 appendix B: secret "12345678901234567890", T=59 s -> 94287082 (last 6 digits 287082)
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', Totp::code($secret, 59));
        $this->assertTrue(Totp::verify($secret, '287082', 59));
        $this->assertFalse(Totp::verify($secret, '000000', 59));
        $this->assertFalse(Totp::verify($secret, 'abc', 59));
    }

    private function enable(User $user): array
    {
        $this->actingAs($user)->post('/profile/two-factor')->assertRedirect();
        $secret = $user->fresh()->two_factor_secret;
        $this->post('/profile/two-factor/confirm', ['code' => Totp::code($secret)])->assertSessionHas('recovery_codes');

        return [$secret, session('recovery_codes')];
    }

    public function test_enabling_needs_a_correct_code_and_hides_the_secret_at_rest(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/profile/two-factor');
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $this->post('/profile/two-factor/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $secret = $user->fresh()->two_factor_secret;
        $this->assertNotSame($secret, DB::table('users')->where('id', $user->id)->value('two_factor_secret'));

        $this->post('/profile/two-factor/confirm', ['code' => Totp::code($secret)]);
        $this->assertTrue($user->fresh()->hasTwoFactor());
    }

    public function test_login_asks_for_a_code_and_accepts_totp(): void
    {
        $user = User::factory()->create(['username' => 'ani', 'password' => 'secret123']);
        [$secret] = $this->enable($user);
        auth()->logout();

        $this->post('/login', ['username' => 'ani', 'password' => 'secret123'])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();

        $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post('/two-factor-challenge', ['code' => Totp::code($secret)])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_recovery_code_works_once(): void
    {
        $user = User::factory()->create(['username' => 'ani', 'password' => 'secret123']);
        [, $codes] = $this->enable($user);

        foreach ([true, false] as $shouldWork) {
            auth()->logout();
            $this->post('/login', ['username' => 'ani', 'password' => 'secret123']);
            $this->post('/two-factor-challenge', ['code' => $codes[0]]);
            $shouldWork ? $this->assertAuthenticated() : $this->assertGuest();
        }
    }

    public function test_wrong_password_never_reaches_the_challenge_and_challenge_needs_a_session(): void
    {
        $user = User::factory()->create(['username' => 'ani', 'password' => 'secret123']);
        $this->enable($user);
        auth()->logout();

        $this->post('/login', ['username' => 'ani', 'password' => 'wrong'])->assertSessionHasErrors('username');
        $this->get('/two-factor-challenge')->assertRedirect('/login');
        $this->post('/two-factor-challenge', ['code' => '123456'])->assertRedirect('/login');
    }

    public function test_challenge_is_rate_limited(): void
    {
        $user = User::factory()->create(['username' => 'ani', 'password' => 'secret123']);
        [$secret] = $this->enable($user);
        auth()->logout();
        $this->post('/login', ['username' => 'ani', 'password' => 'secret123']);

        foreach (range(1, 5) as $i) {
            $this->post('/two-factor-challenge', ['code' => '000000']);
        }
        $this->post('/two-factor-challenge', ['code' => Totp::code($secret)])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_turning_off_needs_the_password_and_superadmin_can_reset(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);
        $this->enable($user);

        $this->delete('/profile/two-factor', ['current_password' => 'nope'])->assertSessionHasErrors('current_password');
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->delete('/profile/two-factor', ['current_password' => 'secret123']);
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $this->enable($user);
        $this->actingAs(User::factory()->create())->delete("/users/{$user->id}/two-factor")->assertForbidden();
        $this->actingAs(User::factory()->superadmin()->create())->delete("/users/{$user->id}/two-factor")->assertRedirect();
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->assertNull($user->fresh()->two_factor_secret);
    }
}
