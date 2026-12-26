<?php

namespace Tests\Feature;

use App\Enums\BrandRole;
use App\Enums\ContentStatus;
use App\Models\Brand;
use App\Models\BrandContentPillar;
use App\Models\BrandKnowledgeItem;
use App\Models\BrandMember;
use App\Models\ContentIdea;
use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ContentIdeaTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_ideas(): void
    {
        $this->get('/ideas')->assertRedirect('/login');
        $this->get('/ideas/create')->assertRedirect('/login');
    }

    public function test_user_can_create_update_and_delete_idea_without_schedule_or_team(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $brand = Brand::factory()->create(['created_by' => $user->id]);
        $pillar = BrandContentPillar::factory()->create(['brand_id' => $brand->id, 'name' => 'Education']);
        $knowledge = BrandKnowledgeItem::factory()->create(['brand_id' => $brand->id]);

        $this->actingAs($user)->post('/ideas', [
            'brand_id' => $brand->id,
            'title' => 'Hook 3 Detik Skincare',
            'status' => 'ready',
            'content_pillar_id' => $pillar->id,
            'content_types' => ['instagram_reel'],
            'brief' => '<p>Mulai dengan pertanyaan relatable.</p><script>alert(1)</script>',
            'brief_references' => [
                ['kind' => 'knowledge', 'id' => $knowledge->id],
                ['kind' => 'link', 'url' => 'https://example.com/ref'],
            ],
            'posts' => [
                'instagram_reel' => [
                    'media_links' => [],
                    'caption' => 'Draft caption untuk reels',
                    'tags' => ['skincare', '#glowup'],
                    'note' => 'Pakai tone santai',
                ],
            ],
        ])->assertSessionHasNoErrors();

        $idea = ContentIdea::query()->firstOrFail();
        $this->assertSame('Hook 3 Detik Skincare', $idea->title);
        $this->assertSame('ready', $idea->status);
        $this->assertSame('<p>Mulai dengan pertanyaan relatable.</p>', $idea->brief);
        $this->assertSame(['instagram_reel'], $idea->contentTypeKeys());
        $this->assertSame(['#skincare', '#glowup'], $idea->posts['instagram_reel']['tags']);

        // Update
        $this->actingAs($user)->put("/ideas/{$idea->id}", [
            'brand_id' => $brand->id,
            'title' => 'Hook 3 Detik Skincare v2',
            'status' => 'ready',
            'content_types' => ['instagram_reel'],
            'brief' => '<p>Updated brief</p>',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Hook 3 Detik Skincare v2', $idea->fresh()->title);

        // Show & Index
        $this->actingAs($user)->get('/ideas')->assertInertia(fn (Assert $p) => $p
            ->component('Ideas/Index')
            ->has('ideas.data', 1));

        $this->actingAs($user)->get("/ideas/{$idea->id}")->assertInertia(fn (Assert $p) => $p
            ->component('Ideas/Editor')
            ->where('idea.title', 'Hook 3 Detik Skincare v2'));

        // Delete
        $this->actingAs($user)->delete("/ideas/{$idea->id}")->assertRedirect('/ideas');
        $this->assertDatabaseMissing('content_ideas', ['id' => $idea->id]);
    }

    public function test_idea_can_be_converted_to_draft_content_plan(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $brand = Brand::factory()->create(['created_by' => $user->id]);
        $pillar = BrandContentPillar::factory()->create(['brand_id' => $brand->id]);

        $idea = new ContentIdea([
            'brand_id' => $brand->id,
            'title' => 'Ide Carousel Ramadhan',
            'status' => 'ready',
            'content_pillar_id' => $pillar->id,
            'brief' => '<p>5 slide edukasi puasa sehat.</p>',
            'brief_references' => [],
            'content_types' => ['instagram_carousel'],
            'posts' => [
                'instagram_carousel' => [
                    'media_links' => [],
                    'caption' => 'Simpan postingan ini!',
                    'tags' => ['#ramadhan'],
                    'note' => 'Slide 1 cover tebal',
                ],
            ],
        ]);
        $idea->created_by = $user->id;
        $idea->save();

        $this->actingAs($user)->post("/ideas/{$idea->id}/convert")
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $idea->refresh();
        $this->assertSame('converted', $idea->status);
        $this->assertNotNull($idea->converted_content_plan_id);

        $plan = ContentPlan::query()->findOrFail($idea->converted_content_plan_id);
        $this->assertSame(ContentStatus::Draft, $plan->status);
        $this->assertSame('Ide Carousel Ramadhan', $plan->title);
        $this->assertSame($pillar->id, $plan->content_pillar_id);
        $this->assertSame(['instagram_carousel'], $plan->contentTypeKeys());
        $this->assertSame('Simpan postingan ini!', $plan->posts->first()->caption);
    }

    public function test_non_superadmin_users_cannot_access_ideas(): void
    {
        $alice = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $bob = User::factory()->create(['role' => User::ROLE_USER]);
        $aliceBrand = Brand::factory()->create(['created_by' => $alice->id]);
        $bobBrand = Brand::factory()->create(['created_by' => $bob->id]);

        BrandMember::create(['brand_id' => $aliceBrand->id, 'user_id' => $alice->id, 'role' => BrandRole::ContentManager->value]);

        $idea = new ContentIdea([
            'brand_id' => $bobBrand->id,
            'title' => 'Ide Bob',
            'status' => 'draft',
        ]);
        $idea->created_by = $bob->id;
        $idea->save();

        $this->actingAs($bob)->get('/ideas')->assertForbidden();
        $this->actingAs($bob)->get('/ideas/create')->assertForbidden();
        $this->actingAs($bob)->get("/ideas/{$idea->id}")->assertForbidden();
        $this->actingAs($bob)->post("/ideas/{$idea->id}/convert")->assertForbidden();
    }
}
