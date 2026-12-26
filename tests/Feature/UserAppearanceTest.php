<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserAppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_and_authenticated_user_can_open_appearance(): void
    {
        $this->get('/profile/appearance')->assertRedirect('/login');

        $user = User::factory()->create();
        $this->actingAs($user)->get('/profile/appearance')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('Profile/Appearance')
                ->where('appearance.theme', 'dark')
                ->where('appearance.bg_type', 'none')
                ->where('userAppearance.theme', 'dark'));
    }

    public function test_appearance_settings_persist_only_for_that_user(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $this->actingAs($alice)->put('/profile/appearance', [
            'theme' => 'light',
            'accent' => '#10B981',
            'bg_type' => 'preset',
            'bg_preset' => 'aurora',
            'bg_overlay' => 45,
            'bg_blur' => 8,
            'glass' => true,
            'header_opacity' => 70,
            'sidebar_opacity' => 55,
            'card_opacity' => 85,
        ])->assertSessionHasNoErrors();

        $alice->refresh();
        $this->assertSame('light', $alice->appearanceSettings()['theme']);
        $this->assertSame('#10b981', $alice->appearanceSettings()['accent']);
        $this->assertSame('preset', $alice->appearanceSettings()['bg_type']);
        $this->assertSame('aurora', $alice->appearanceSettings()['bg_preset']);
        $this->assertSame(45, $alice->appearanceSettings()['bg_overlay']);
        $this->assertSame(8, $alice->appearanceSettings()['bg_blur']);
        $this->assertTrue($alice->appearanceSettings()['glass']);
        $this->assertSame(70, $alice->appearanceSettings()['header_opacity']);
        $this->assertSame(55, $alice->appearanceSettings()['sidebar_opacity']);
        $this->assertSame(85, $alice->appearanceSettings()['card_opacity']);

        // Another user remains unaffected
        $this->actingAs($bob)->get('/')->assertInertia(fn (Assert $p) => $p
            ->where('userAppearance.theme', 'dark')
            ->where('userAppearance.accent', null)
            ->where('userAppearance.bg_type', 'none'));
    }

    public function test_background_image_upload_private_streaming_delete_and_reset(): void
    {
        Storage::fake('media');
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $this->actingAs($alice)->post('/profile/appearance/background', [
            'background' => UploadedFile::fake()->image('wallpaper.jpg'),
        ])->assertSessionHasNoErrors();

        $alice->refresh();
        $path = $alice->background_path;
        $this->assertNotNull($path);
        Storage::disk('media')->assertExists($path);
        $this->assertSame('image', $alice->appearanceSettings()['bg_type']);

        // Alice can stream her background; Bob has no background and gets 404
        $this->actingAs($alice)->get('/profile/appearance/background')->assertOk();
        $this->actingAs($bob)->get('/profile/appearance/background')->assertNotFound();

        // Deleting background removes file and reverts bg_type to none
        $this->actingAs($alice)->delete('/profile/appearance/background')->assertSessionHasNoErrors();
        Storage::disk('media')->assertMissing($path);
        $alice->refresh();
        $this->assertNull($alice->background_path);
        $this->assertSame('none', $alice->appearanceSettings()['bg_type']);

        // Re-upload then reset clears everything
        $this->actingAs($alice)->post('/profile/appearance/background', [
            'background' => UploadedFile::fake()->image('wallpaper2.png'),
        ])->assertSessionHasNoErrors();
        $path2 = $alice->fresh()->background_path;

        $this->actingAs($alice)->post('/profile/appearance/reset')->assertSessionHasNoErrors();
        Storage::disk('media')->assertMissing($path2);
        $this->assertNull($alice->fresh()->appearance);
        $this->assertNull($alice->fresh()->background_path);
    }

    public function test_validation_rejects_invalid_appearance_values_and_non_image_backgrounds(): void
    {
        Storage::fake('media');
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile/appearance', [
            'theme' => 'neon',
            'accent' => 'red',
            'bg_type' => 'preset',
            'bg_preset' => 'unknown',
            'bg_overlay' => 95,
            'bg_blur' => 25,
            'glass' => false,
            'header_opacity' => 5,
            'sidebar_opacity' => 110,
            'card_opacity' => 0,
        ])->assertSessionHasErrors(['theme', 'accent', 'bg_preset', 'bg_overlay', 'bg_blur', 'header_opacity', 'sidebar_opacity', 'card_opacity']);

        $this->actingAs($user)->post('/profile/appearance/background', [
            'background' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors('background');
    }
}
