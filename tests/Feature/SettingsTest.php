<?php

namespace Tests\Feature;

use App\Models\User;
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
        Storage::fake('local');
        $this->actingAs($this->admin())->post('/settings/general', [
            'app_name' => 'App', 'timezone' => 'Asia/Jakarta', 'allow_registration' => true,
            'logo' => UploadedFile::fake()->image('logo.png'),
        ])->assertSessionHasNoErrors();
        $path = Settings::get('logo_path');
        Storage::disk('local')->assertExists($path);

        auth()->logout();
        $this->get('/branding/logo')->assertOk();

        $this->actingAs($this->admin())->post('/settings/general', [
            'app_name' => 'App', 'timezone' => 'Asia/Jakarta', 'allow_registration' => true, 'remove_logo' => true,
        ]);
        Storage::disk('local')->assertMissing($path);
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
}
