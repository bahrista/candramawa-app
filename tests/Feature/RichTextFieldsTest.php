<?php

namespace Tests\Feature;

use App\Enums\BrandRole;
use App\Models\Brand;
use App\Models\BrandKnowledgeItem;
use App\Models\BrandMember;
use App\Models\BrandProduct;
use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RichTextFieldsTest extends TestCase
{
    use RefreshDatabase;

    private function manager(Brand $brand): User
    {
        $user = User::factory()->create();
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $user->id, 'role' => BrandRole::ContentManager]);

        return $user;
    }

    public function test_knowledge_content_is_cleaned_and_shown_as_html(): void
    {
        $brand = Brand::factory()->create();
        $me = $this->manager($brand);

        $this->actingAs($me)->post("/brands/{$brand->id}/knowledge", [
            'title' => 'Tone', 'content' => '<p>Be <strong>warm</strong><script>alert(1)</script></p>', 'links' => [],
        ])->assertSessionHasNoErrors();

        $item = BrandKnowledgeItem::query()->latest('id')->first();
        $this->assertSame('<p>Be <strong>warm</strong></p>', $item->content);

        $this->get("/brands/{$brand->id}/knowledge/{$item->id}")->assertInertia(fn ($p) => $p->where('item.content', '<p>Be <strong>warm</strong></p>'));
    }

    public function test_an_empty_editor_counts_as_missing_and_the_length_limit_counts_text_not_tags(): void
    {
        $brand = Brand::factory()->create();
        $me = $this->manager($brand);
        $this->actingAs($me);

        $this->post("/brands/{$brand->id}/knowledge", ['title' => 'T', 'content' => '<p></p>', 'links' => []])->assertSessionHasErrors('content');
        $this->post("/brands/{$brand->id}/knowledge", ['title' => 'T', 'content' => '<p>'.str_repeat('a', 20001).'</p>', 'links' => []])->assertSessionHasErrors('content');
        $this->post("/brands/{$brand->id}/knowledge", ['title' => 'T', 'content' => '<p>'.str_repeat('a', 20000).'</p>', 'links' => []])->assertSessionHasNoErrors();
    }

    public function test_old_plain_text_entries_open_as_paragraphs(): void
    {
        $brand = Brand::factory()->create();
        $me = $this->manager($brand);
        $item = BrandKnowledgeItem::factory()->create(['brand_id' => $brand->id, 'content' => "Line one\n\nLine two"]);

        $this->actingAs($me)->get("/brands/{$brand->id}/knowledge/{$item->id}/edit")->assertInertia(fn ($p) => $p
            ->where('item.content', '<p>Line one</p><p>Line two</p>'));
    }

    public function test_product_description_and_benefits_are_rich_and_limited(): void
    {
        $brand = Brand::factory()->create();
        $me = $this->manager($brand);
        $this->actingAs($me);

        $this->post("/brands/{$brand->id}/products", [
            'type' => 'product', 'name' => 'Latte', 'is_active' => true, 'links' => [],
            'description' => '<p>Nice <u>latte</u></p>', 'key_benefits' => '<ul><li onclick="x()">Local beans</li></ul>',
        ])->assertSessionHasNoErrors();

        $product = BrandProduct::query()->latest('id')->first();
        $this->assertSame('<p>Nice <u>latte</u></p>', $product->description);
        $this->assertSame('<ul><li>Local beans</li></ul>', $product->key_benefits);

        $this->post("/brands/{$brand->id}/products", [
            'type' => 'product', 'name' => 'X', 'is_active' => true, 'links' => [], 'key_benefits' => '<p>'.str_repeat('a', 3001).'</p>',
        ])->assertSessionHasErrors('key_benefits');
    }

    public function test_a_product_photo_can_be_uploaded_replaced_and_removed_and_stays_private(): void
    {
        Storage::fake('media');
        $brand = Brand::factory()->create();
        $me = $this->manager($brand);
        $stranger = User::factory()->create();
        $base = ['type' => 'product', 'name' => 'Latte', 'is_active' => true, 'links' => []];

        $this->actingAs($me)->post("/brands/{$brand->id}/products", $base + ['photo' => UploadedFile::fake()->image('a.jpg')])->assertSessionHasNoErrors();
        $product = BrandProduct::query()->latest('id')->first();
        $first = $product->photo_path;
        Storage::disk('media')->assertExists($first);

        $this->get("/brands/{$brand->id}/products/{$product->id}/photo")->assertOk();
        $this->actingAs($stranger)->get("/brands/{$brand->id}/products/{$product->id}/photo")->assertForbidden();

        $this->actingAs($me)->put("/brands/{$brand->id}/products/{$product->id}", $base + ['photo' => UploadedFile::fake()->image('b.png')])->assertSessionHasNoErrors();
        $product->refresh();
        $this->assertNotSame($first, $product->photo_path);
        Storage::disk('media')->assertMissing($first);

        $second = $product->photo_path;
        $this->put("/brands/{$brand->id}/products/{$product->id}", $base + ['remove_photo' => true])->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->photo_path);
        Storage::disk('media')->assertMissing($second);
    }

    public function test_only_pictures_are_accepted_as_product_photo(): void
    {
        Storage::fake('media');
        $brand = Brand::factory()->create();

        $this->actingAs($this->manager($brand))->post("/brands/{$brand->id}/products", [
            'type' => 'product', 'name' => 'Latte', 'is_active' => true, 'links' => [],
            'photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('photo');
    }

    public function test_editor_pictures_upload_and_open_for_logged_in_people_only(): void
    {
        Storage::fake('media');
        $me = User::factory()->create();

        $url = $this->actingAs($me)->postJson('/editor-images', ['image' => UploadedFile::fake()->image('shot.png')])
            ->assertOk()->json('url');
        $this->assertMatchesRegularExpression('~^/editor-images/[A-Za-z0-9]{40}\.png$~', $url);

        $this->get($url)->assertOk();
        $this->get('/editor-images/'.str_repeat('b', 40).'.png')->assertNotFound();
        $this->get('/editor-images/..%2F..%2F.env')->assertNotFound();

        $this->postJson('/editor-images', ['image' => UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml')])->assertUnprocessable();
        $this->postJson('/editor-images', ['image' => UploadedFile::fake()->create('x.pdf', 1, 'application/pdf')])->assertUnprocessable();

        auth()->logout();
        $this->flushSession();
        $this->get($url)->assertRedirect('/login');
        $this->postJson('/editor-images', ['image' => UploadedFile::fake()->image('a.png')])->assertUnauthorized();
    }

    public function test_the_brief_is_cleaned_limited_and_old_text_is_converted(): void
    {
        $me = User::factory()->create();
        $brand = Brand::factory()->create(['created_by' => $me->id]);
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $me->id, 'role' => BrandRole::BrandOwner]);
        $plan = ContentPlan::factory()->create(['content_manager_id' => $me->id, 'brand_id' => $brand->id, 'brief' => "Old brief\nline two"]);

        $this->actingAs($me)->get("/content-plans/{$plan->id}")->assertInertia(fn ($p) => $p->where('plan.brief', '<p>Old brief<br>line two</p>'));

        $payload = ['action' => 'save', 'brand_id' => $brand->id, 'title' => 'T', 'content_types' => [], 'posts' => [], 'deadline_mode' => 'auto'];
        $this->put("/content-plans/{$plan->id}", $payload + ['brief' => '<p>New <strong>brief</strong><script>x</script></p>'])->assertSessionHasNoErrors();
        $this->assertSame('<p>New <strong>brief</strong></p>', $plan->fresh()->brief);

        $this->put("/content-plans/{$plan->id}", $payload + ['brief' => '<p>'.str_repeat('a', 10001).'</p>'])->assertSessionHasErrors('brief');
    }
}
