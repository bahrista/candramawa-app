<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\BrandProduct;
use App\Models\User;
use App\Support\Media;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BrandStorageTest extends TestCase
{
    use RefreshDatabase;

    private function s3(array $o = []): array
    {
        return array_replace(['driver' => 's3', 'key' => 'AKIA', 'secret' => 'shh', 'bucket' => 'b1', 'region' => 'auto', 'endpoint' => 'https://x.r2.test'], $o);
    }

    public function test_only_a_superadmin_sets_brand_storage(): void
    {
        $brand = Brand::factory()->create();
        $owner = User::factory()->create();
        $brand->forceFill(['created_by' => $owner->id])->save();

        $this->actingAs($owner)->put("/brands/{$brand->id}/storage", $this->s3())->assertForbidden();
        $this->assertNull($brand->fresh()->storage);

        $this->actingAs(User::factory()->superadmin()->create())->put("/brands/{$brand->id}/storage", $this->s3())->assertSessionHasNoErrors();
        $this->assertSame('b1', $brand->fresh()->storage['bucket']);
    }

    public function test_secret_is_encrypted_hidden_and_kept_when_blank(): void
    {
        $admin = User::factory()->superadmin()->create();
        $brand = Brand::factory()->create();

        $this->actingAs($admin)->put("/brands/{$brand->id}/storage", $this->s3())->assertSessionHasNoErrors();

        $raw = DB::table('brands')->where('id', $brand->id)->value('storage');
        $this->assertStringNotContainsString('shh', $raw);
        $this->assertArrayNotHasKey('storage', $brand->fresh()->toArray());

        $this->put("/brands/{$brand->id}/storage", $this->s3(['secret' => '', 'bucket' => 'b2']))->assertSessionHasNoErrors();
        $this->assertSame('shh', $brand->fresh()->storage['secret']);
        $this->assertSame('b2', $brand->fresh()->storage['bucket']);

        $this->put("/brands/{$brand->id}/storage", ['driver' => 'default']);
        $this->assertNull($brand->fresh()->storage);
    }

    public function test_s3_requires_key_bucket_and_secret(): void
    {
        $admin = User::factory()->superadmin()->create();
        $brand = Brand::factory()->create();

        $this->actingAs($admin)->put("/brands/{$brand->id}/storage", ['driver' => 's3'])->assertSessionHasErrors(['key', 'bucket', 'secret']);
    }

    public function test_brand_files_use_the_brand_disk_and_fall_back_to_shared(): void
    {
        Storage::fake('media');
        $brand = Brand::factory()->create();
        $other = Brand::factory()->create();
        $this->assertSame(Storage::disk('media')->path(''), Media::forBrand($brand)->path(''));

        // A brand with an S3 config gets its own disk object (not the shared one).
        $brand->storage = $this->s3();
        $brand->save();
        $this->assertNotNull($brand->fresh()->storageDisk());
        $this->assertNull($other->fresh()->storageDisk());

        // Existing shared file is still served until it is copied.
        Storage::disk('media')->put('brand-logos/a.png', 'img');
        $brand->forceFill(['logo_path' => 'brand-logos/a.png'])->save();
        $this->assertSame(Storage::disk('media'), Media::locate($other->forceFill(['logo_path' => 'brand-logos/a.png']), 'brand-logos/a.png'));
    }

    public function test_copy_brand_files_between_disks(): void
    {
        Storage::fake('from');
        Storage::fake('to');
        $brand = Brand::factory()->create();
        $brand->forceFill(['logo_path' => 'brand-logos/l.png'])->save();
        BrandProduct::factory()->create(['brand_id' => $brand->id, 'photo_path' => 'product-photos/p.jpg']);
        Storage::disk('from')->put('brand-logos/l.png', 'a');
        Storage::disk('from')->put('product-photos/p.jpg', 'b');

        [$copied, $failed] = Media::copyBrandFiles($brand, Storage::disk('from'), Storage::disk('to'));

        $this->assertSame([2, 0], [$copied, $failed]);
        Storage::disk('to')->assertExists('product-photos/p.jpg');
    }

    public function test_content_photos_belong_to_a_brand_and_are_copied_with_it(): void
    {
        Storage::fake('media');
        $brand = Brand::factory()->create();
        $admin = User::factory()->superadmin()->create();

        $this->actingAs($admin)->postJson('/content-media', ['image' => \Illuminate\Http\UploadedFile::fake()->image('a.png')])->assertUnprocessable();

        $url = $this->postJson('/content-media', ['brand_id' => $brand->id, 'image' => \Illuminate\Http\UploadedFile::fake()->image('a.png')])->assertOk()->json('url');
        $file = $admin->mediaFiles()->first();
        $this->assertSame($brand->id, $file->brand_id);
        $this->assertContains('content-media/'.$file->name, $brand->filePaths());
        $this->get($url)->assertOk();

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->postJson('/content-media', ['brand_id' => $brand->id, 'image' => \Illuminate\Http\UploadedFile::fake()->image('b.png')])->assertForbidden();

        // Deleting the photo removes the file.
        $this->actingAs($admin)->deleteJson("/content-media/{$file->id}")->assertOk();
        Storage::disk('media')->assertMissing('content-media/'.$file->name);
    }

    public function test_moving_storage_copies_every_content_photo_not_just_the_first_batch(): void
    {
        $from = Storage::fake('from');
        $to = Storage::fake('to');
        $brand = Brand::factory()->create();
        $user = User::factory()->create();

        foreach (range(1, 55) as $i) {
            $name = str_pad((string) $i, 40, 'a', STR_PAD_LEFT).'.png';
            $user->mediaFiles()->create(['brand_id' => $brand->id, 'name' => $name, 'original_name' => 'x.png', 'size' => 1]);
            $from->put('content-media/'.$name, 'img');
        }

        [$copied, $failed] = Media::copyBrandFiles($brand, $from, $to);

        $this->assertSame([55, 0], [$copied, $failed]);
        $this->assertCount(55, $to->allFiles('content-media'));
        $this->assertCount(55, $from->allFiles('content-media'), 'The old storage keeps its files.');
    }
}
