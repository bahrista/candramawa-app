<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;
use App\Rules\MediaLink;
use App\Support\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ContentMediaUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_photo_can_be_uploaded_and_read_back_but_only_when_logged_in(): void
    {
        Storage::fake(Media::DISK);
        $user = User::factory()->superadmin()->create();
        $brand = Brand::factory()->create();

        $res = $this->actingAs($user)->postJson('/content-media', ['brand_id' => $brand->id, 'image' => UploadedFile::fake()->image('a.png')])->assertOk();
        $url = $res->json('url');

        $this->assertMatchesRegularExpression(MediaLink::UPLOAD, $url);
        $this->actingAs($user)->get($url)->assertOk();
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $this->get($url)->assertRedirect();
    }

    public function test_only_photos_are_accepted(): void
    {
        Storage::fake(Media::DISK);
        $brand = Brand::factory()->create();
        $this->actingAs(User::factory()->superadmin()->create())
            ->postJson('/content-media', ['brand_id' => $brand->id, 'image' => UploadedFile::fake()->create('v.mp4', 100, 'video/mp4')])
            ->assertUnprocessable();
    }

    public function test_the_media_rule_takes_drive_links_and_existing_uploads_only(): void
    {
        Storage::fake(Media::DISK);
        $name = str_repeat('a', 40).'.jpg';
        Media::disk()->put('content-media/'.$name, 'x');

        $ok = fn ($v) => ! Validator::make(['m' => $v], ['m' => [new MediaLink]])->fails();

        $this->assertTrue($ok('/content-media/'.$name));
        $this->assertTrue($ok('https://drive.google.com/file/d/abcdefghij1234/view'));
        $this->assertFalse($ok('/content-media/'.str_repeat('b', 40).'.jpg')); // not stored
        $this->assertFalse($ok('/content-media/../../.env'));
        $this->assertFalse($ok('https://example.com/a.jpg'));
    }

    public function test_the_library_lists_only_my_photos_and_delete_checks_use(): void
    {
        Storage::fake(Media::DISK);
        $brand = Brand::factory()->create();
        $me = User::factory()->superadmin()->create();
        $other = User::factory()->superadmin()->create();

        $mine = $this->actingAs($me)->postJson('/content-media', ['brand_id' => $brand->id, 'image' => UploadedFile::fake()->image('a.png')])->json('url');
        $this->actingAs($other)->postJson('/content-media', ['brand_id' => $brand->id, 'image' => UploadedFile::fake()->image('b.png')])->assertOk();

        $list = $this->actingAs($me)->getJson('/content-media')->assertOk();
        $this->assertSame([$mine], collect($list->json('items'))->pluck('url')->all());

        $file = $me->mediaFiles()->first();
        $this->actingAs($other)->deleteJson("/content-media/{$file->id}")->assertNotFound();

        $plan = ContentPlan::factory()->create();
        $plan->posts()->create(['content_type' => 'instagram_post', 'media_links' => [$mine]]);
        $this->actingAs($me)->deleteJson("/content-media/{$file->id}")->assertUnprocessable();

        $plan->posts()->delete();
        $this->actingAs($me)->deleteJson("/content-media/{$file->id}")->assertOk();
        $this->assertFalse(Media::disk()->exists('content-media/'.$file->name));
        $this->assertDatabaseMissing('media_files', ['id' => $file->id]);
    }
}
