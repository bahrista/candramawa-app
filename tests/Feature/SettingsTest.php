<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Appearance;
use App\Support\Media;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->superadmin()->create();
    }

    public function test_only_superadmin_can_open_settings(): void
    {
        $this->get('/settings/general')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/settings/general')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/settings/email')->assertForbidden();
        $this->actingAs($this->admin())->get('/settings')->assertRedirect('/settings/general');
        $this->get('/settings/general')->assertOk();
        $this->get('/settings/email')->assertOk();
    }

    public function test_general_settings_save_and_apply_to_config(): void
    {
        $this->actingAs($this->admin())->post('/settings/general', [
            'app_name' => 'Candra Planner', 'timezone' => 'Asia/Makassar', 'allow_registration' => true,
        ])->assertSessionHasNoErrors();

        $this->assertSame('Candra Planner', Settings::get('app_name'));
        Settings::apply();
        $this->assertSame('Candra Planner', config('app.name'));
        $this->assertSame('Asia/Makassar', config('content.timezone'));
        $this->assertSame('UTC', config('app.timezone')); // storage stays UTC
        $this->post('/settings/general', ['app_name' => 'x', 'timezone' => 'Mars/Base', 'allow_registration' => true])
            ->assertSessionHasErrors('timezone');
    }

    public function test_accent_color_and_font_style_are_saved_and_rendered(): void
    {
        $base = ['app_name' => 'X', 'timezone' => 'Asia/Jakarta', 'allow_registration' => true];
        $this->actingAs($this->admin())->post('/settings/general', $base + ['accent_color' => '#be123c', 'font_style' => 'poppins'])
            ->assertSessionHasNoErrors();

        $this->assertSame('#be123c', Appearance::accent());
        $this->get('/settings/general')->assertOk()
            ->assertSee('--color-indigo-600:#be123c', false)
            ->assertSee("--font-sans:'Poppins'", false);

        $this->post('/settings/general', $base + ['accent_color' => '#ffff99', 'font_style' => 'poppins'])->assertSessionHasErrors('accent_color');
        $this->post('/settings/general', $base + ['accent_color' => 'red', 'font_style' => 'poppins'])->assertSessionHasErrors('accent_color');
        $this->post('/settings/general', $base + ['accent_color' => '#111111', 'font_style' => 'comic'])->assertSessionHasErrors('font_style');

        $this->post('/settings/general', $base + ['accent_color' => '#111111', 'font_style' => 'default'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('--color-indigo-600', Appearance::css());
    }

    public function test_registration_can_be_switched_off(): void
    {
        $this->get('/register')->assertOk();

        $this->actingAs($this->admin())->post('/settings/general', [
            'app_name' => 'App', 'timezone' => 'Asia/Jakarta', 'allow_registration' => false,
        ]);
        auth()->logout();

        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'a', 'username' => 'abc', 'email' => 'a@b.test', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
            ->assertNotFound();
    }

    public function test_logo_upload_is_public_and_can_be_removed(): void
    {
        Storage::fake('media');
        $this->actingAs($this->admin())->post('/settings/general', [
            'app_name' => 'App', 'timezone' => 'Asia/Jakarta', 'allow_registration' => true,
            'logo' => UploadedFile::fake()->image('logo.png'),
        ])->assertSessionHasNoErrors();
        $path = Settings::get('logo_path');
        Storage::disk('media')->assertExists($path);

        auth()->logout();
        $this->get('/branding/logo')->assertOk();

        $this->actingAs($this->admin())->post('/settings/general', [
            'app_name' => 'App', 'timezone' => 'Asia/Jakarta', 'allow_registration' => true, 'remove_logo' => true,
        ]);
        Storage::disk('media')->assertMissing($path);
    }

    public function test_email_settings_encrypt_password_and_blank_keeps_it(): void
    {
        $payload = [
            'mail_host' => 'mail.candramawa.co.id', 'mail_port' => 587, 'mail_username' => 'noreply@candramawa.co.id',
            'mail_encryption' => 'tls', 'mail_from_address' => 'noreply@candramawa.co.id', 'mail_from_name' => 'Candra',
        ];
        $this->actingAs($this->admin())->put('/settings/email', $payload + ['mail_password' => 'smtp-secret'])->assertSessionHasNoErrors();

        $this->assertNotSame('smtp-secret', DB::table('settings')->where('key', 'mail_password')->value('value'));
        $this->assertSame('smtp-secret', Settings::get('mail_password'));

        $this->put('/settings/email', $payload + ['mail_password' => ''])->assertSessionHasNoErrors();
        $this->assertSame('smtp-secret', Settings::get('mail_password'));

        Settings::apply();
        $this->assertSame('mail.candramawa.co.id', config('mail.mailers.smtp.host'));
        $this->assertSame('smtp-secret', config('mail.mailers.smtp.password'));

        // The saved password is never sent back to the browser.
        $this->get('/settings/email')->assertOk()->assertDontSee('smtp-secret');
    }

    public function test_test_email_sends_and_reports_failures(): void
    {
        Mail::fake();
        $this->actingAs($this->admin())->post('/settings/email/test', ['to' => 'me@candramawa.co.id'])->assertSessionHas('success');

        Mail::shouldReceive('raw')->andThrow(new \RuntimeException('boom'));
        $this->post('/settings/email/test', ['to' => 'me@candramawa.co.id'])->assertSessionHasErrors('to');
    }

    public function test_media_settings_validate_encrypt_the_secret_and_switch_the_disk(): void
    {
        $this->actingAs($this->admin());

        $this->put('/settings/media', ['media_driver' => 's3', 'media_max_mb' => 2])
            ->assertSessionHasErrors(['media_s3_key', 'media_s3_bucket', 'media_s3_secret']);
        $this->put('/settings/media', ['media_driver' => 'local', 'media_max_mb' => 99])->assertSessionHasErrors('media_max_mb');

        $this->put('/settings/media', [
            'media_driver' => 's3', 'media_max_mb' => 5, 'media_s3_key' => 'AKIA123', 'media_s3_secret' => 's3-secret-value',
            'media_s3_bucket' => 'candra', 'media_s3_region' => 'auto', 'media_s3_endpoint' => 'https://acc.r2.cloudflarestorage.com',
        ])->assertSessionHasNoErrors();

        $this->assertNotSame('s3-secret-value', DB::table('settings')->where('key', 'media_s3_secret')->value('value'));
        Settings::apply();
        $this->assertSame('s3', config('filesystems.disks.media.driver'));
        $this->assertSame('candra', config('filesystems.disks.media.bucket'));
        $this->assertSame(5, Media::maxMb());

        $this->get('/settings/media')->assertOk()->assertDontSee('s3-secret-value');

        // a blank secret keeps the saved one; back to local drops the S3 disk
        $this->put('/settings/media', ['media_driver' => 's3', 'media_max_mb' => 5, 'media_s3_key' => 'AKIA123', 'media_s3_bucket' => 'candra'])->assertSessionHasNoErrors();
        $this->assertSame('s3-secret-value', Settings::get('media_s3_secret'));
        $this->put('/settings/media', ['media_driver' => 'local', 'media_max_mb' => 2]);
        $this->assertNull(Settings::mediaDisk());
    }

    public function test_media_settings_need_the_settings_permission(): void
    {
        $this->actingAs(User::factory()->create())->get('/settings/media')->assertForbidden();
    }

    public function test_upload_limit_follows_the_setting(): void
    {
        Storage::fake('media');
        Settings::set('media_max_mb', '1');
        $user = User::factory()->create();

        $this->actingAs($user)->post('/profile/avatar', ['avatar' => UploadedFile::fake()->image('a.png')->size(1500)])->assertSessionHasErrors('avatar');
        $this->post('/profile/avatar', ['avatar' => UploadedFile::fake()->image('a.png')->size(500)])->assertSessionHasNoErrors();
    }

    public function test_copy_command_copies_missing_files_to_the_media_disk(): void
    {
        Storage::fake('local');
        Storage::fake('media');
        Storage::disk('local')->put('avatars/a.png', 'a');
        Storage::disk('local')->put('brand-logos/b.png', 'b');
        Storage::disk('media')->put('brand-logos/b.png', 'already');

        $this->artisan('media:copy')->assertSuccessful();

        Storage::disk('media')->assertExists('avatars/a.png');
        $this->assertSame('already', Storage::disk('media')->get('brand-logos/b.png'));
    }
}
