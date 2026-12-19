<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\CustomContentType;
use App\Models\User;
use App\Support\ContentTypes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BrandAssetsAndTypesTest extends TestCase
{
    use RefreshDatabase;

    public function test_digital_assets_are_managed_by_brand_managers_only(): void
    {
        $brand = Brand::factory()->create();
        $admin = User::factory()->superadmin()->create();
        $body = ['platform' => 'instagram', 'username' => '@cm', 'url' => 'https://instagram.com/cm', 'note' => 'main'];

        $this->actingAs(User::factory()->create())->post("/brands/{$brand->id}/assets", $body)->assertForbidden();

        $this->actingAs($admin)->post("/brands/{$brand->id}/assets", $body)->assertSessionHasNoErrors();
        $asset = $brand->digitalAssets()->first();
        $this->assertSame('@cm', $asset->username);

        $this->post("/brands/{$brand->id}/assets", ['platform' => 'nope', 'url' => 'javascript:alert(1)'])->assertSessionHasErrors(['platform', 'url']);
        $this->put("/brands/{$brand->id}/assets/{$asset->id}", [...$body, 'username' => '@new'])->assertSessionHasNoErrors();
        $this->assertSame('@new', $asset->fresh()->username);
        $this->get("/brands/{$brand->id}?tab=assets")->assertOk()->assertInertia(fn ($p) => $p->has('assets', 1));
        $this->delete("/brands/{$brand->id}/assets/{$asset->id}");
        $this->assertSame(0, $brand->digitalAssets()->count());
    }

    public function test_drive_only_brand_rejects_uploads(): void
    {
        Storage::fake('media');
        $admin = User::factory()->superadmin()->create();
        $brand = Brand::factory()->create();
        $photo = fn () => UploadedFile::fake()->image('a.png');

        $this->actingAs($admin)->put("/brands/{$brand->id}/storage", ['driver' => 'default', 'content_media_upload' => false])->assertSessionHasNoErrors();
        $this->assertFalse($brand->fresh()->content_media_upload);
        $this->postJson('/content-media', ['brand_id' => $brand->id, 'image' => $photo()])->assertStatus(422);

        $this->put("/brands/{$brand->id}/storage", ['driver' => 'default', 'content_media_upload' => true]);
        $this->postJson('/content-media', ['brand_id' => $brand->id, 'image' => $photo()])->assertOk();
    }

    public function test_custom_content_types_appear_under_other(): void
    {
        $admin = User::factory()->superadmin()->create();
        $this->actingAs(User::factory()->create())->post('/settings/content-types', ['label' => 'X', 'max_media' => 3])->assertForbidden();

        $this->actingAs($admin)->post('/settings/content-types', ['label' => 'Brochure', 'has_text' => true, 'max_media' => 5])->assertSessionHasNoErrors();
        $type = CustomContentType::first();

        $found = ContentTypes::find($type->key());
        $this->assertSame('Brochure', $found['full_label']);
        $this->assertSame('other', $found['platform']);
        $this->assertContains($type->key(), ContentTypes::keys());

        $this->delete("/settings/content-types/{$type->id}");
        $this->assertNull(ContentTypes::find($type->key()));
    }
}
