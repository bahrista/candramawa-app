<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Models\Brand;
use App\Models\BrandContentPillar;
use App\Models\BrandKnowledgeItem;
use App\Models\BrandProduct;
use App\Models\ContentIdea;
use App\Models\ContentPlan;
use App\Models\StrategyDeck;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StrategyDeckTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_strategy_decks(): void
    {
        $this->get('/strategy-decks')->assertRedirect('/login');
        $this->get('/strategy-decks/create')->assertRedirect('/login');
    }

    public function test_user_can_create_deck_starting_with_zero_sections(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $brand = Brand::factory()->create(['created_by' => $user->id]);

        $this->actingAs($user)->post('/strategy-decks', [
            'brand_id' => $brand->id,
            'title' => 'Empty Canvas Deck',
            'status' => 'draft',
            'period_type' => 'monthly',
            'sections' => [],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $deck = StrategyDeck::query()->firstOrFail();
        $this->assertSame('Empty Canvas Deck', $deck->title);
        $this->assertSame([], $deck->sections);
    }

    public function test_user_can_create_present_duplicate_and_delete_widget_based_deck(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $brand = Brand::factory()->create(['created_by' => $user->id]);
        $kb = BrandKnowledgeItem::factory()->create(['brand_id' => $brand->id]);
        $product = BrandProduct::factory()->create(['brand_id' => $brand->id]);

        $idea = new ContentIdea([
            'brand_id' => $brand->id,
            'title' => 'Ide Launch Video',
            'status' => 'ready',
            'brief' => '<p>Video teaser 30 detik</p>',
        ]);
        $idea->created_by = $user->id;
        $idea->save();

        $plan = new ContentPlan([
            'brand_id' => $brand->id,
            'title' => 'Reels Teaser',
            'deadline_mode' => ContentPlan::DEADLINE_AUTO,
        ]);
        $plan->content_manager_id = $user->id;
        $plan->status = ContentStatus::Draft;
        $plan->save();

        $sections = [
            [
                'id' => 'sec_1',
                'title' => 'Overview & Media',
                'subtitle' => 'Custom blank section',
                'layout' => 'two_col',
                'enabled' => true,
                'widgets' => [
                    ['id' => 'w1', 'type' => 'title', 'col' => 0, 'data' => ['level' => 'h2', 'text' => 'Tentang Brand', 'align' => 'left']],
                    ['id' => 'w2', 'type' => 'text', 'col' => 0, 'data' => ['html' => '<p>Brand skincare lokal</p><script>alert(1)</script>']],
                    ['id' => 'w3', 'type' => 'image', 'col' => 1, 'data' => ['url' => 'https://example.com/hero.jpg', 'caption' => 'Hero', 'aspect' => 'wide']],
                    ['id' => 'w4', 'type' => 'embed', 'col' => 1, 'data' => ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'title' => 'TVC', 'notes' => '']],
                    ['id' => 'w5', 'type' => 'table', 'col' => 0, 'data' => ['headers' => ['Channel', 'Role'], 'rows' => [['IG', 'Awareness']]]],
                    ['id' => 'w6', 'type' => 'callout', 'col' => 0, 'data' => ['label' => 'Big Idea', 'text' => '#Glow2027', 'tone' => 'accent']],
                    ['id' => 'w7', 'type' => 'link_card', 'col' => 1, 'data' => ['items' => [['title' => 'Figma', 'url' => 'https://figma.com/file/abc', 'description' => 'Moodboard']]]],
                    ['id' => 'w8', 'type' => 'divider', 'col' => 0, 'data' => ['style' => 'line']],
                ],
            ],
            [
                'id' => 'sec_2',
                'title' => 'Strategy & Data',
                'subtitle' => '',
                'layout' => 'single',
                'enabled' => true,
                'widgets' => [
                    ['id' => 'w9', 'type' => 'content_idea', 'col' => 0, 'data' => ['idea_ids' => [$idea->id], 'content_plan_ids' => [$plan->id], 'drafts' => []]],
                    ['id' => 'w10', 'type' => 'knowledge_base', 'col' => 0, 'data' => ['knowledge_ids' => [$kb->id], 'drafts' => []]],
                    ['id' => 'w11', 'type' => 'product_service', 'col' => 0, 'data' => ['product_ids' => [$product->id], 'drafts' => []]],
                    ['id' => 'w12', 'type' => 'content_pillar', 'col' => 0, 'data' => ['items' => [['pillar_id' => null, 'name' => 'Edukasi', 'percentage' => 60, 'description' => 'Tips', 'sample_topics' => 'Skincare 101']]]],
                    ['id' => 'w13', 'type' => 'kpi', 'col' => 0, 'data' => ['items' => [['channel' => 'IG', 'metric' => 'Reach', 'baseline' => '10K', 'target' => '50K', 'unit' => 'views', 'period' => 'Monthly', 'notes' => '']]]],
                    ['id' => 'w14', 'type' => 'calendar_plan', 'col' => 0, 'data' => ['mode' => 'yearly', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'items' => [['period_label' => 'Q1', 'date_start' => '2027-01-01', 'date_end' => '2027-03-31', 'theme' => 'Launch', 'pillar' => 'Edukasi', 'channel' => 'IG', 'deliverable' => '12 Reels', 'notes' => '']]]],
                    ['id' => 'w15', 'type' => 'checklist', 'col' => 0, 'data' => ['items' => [['category' => 'Talent', 'item' => 'KOL', 'pic' => 'Budi', 'status' => 'ready', 'notes' => '']]]],
                    ['id' => 'w16', 'type' => 'matrix', 'col' => 0, 'data' => ['preset' => 'stp', 'cells' => [['title' => 'Segmenting', 'body' => 'Gen Z']]]],
                    ['id' => 'w17', 'type' => 'allocation', 'col' => 0, 'data' => ['title' => 'Budget', 'items' => [['label' => 'Meta Ads', 'percentage' => 70, 'notes' => '']]]],
                ],
            ],
        ];

        $this->actingAs($user)->post('/strategy-decks', [
            'brand_id' => $brand->id,
            'title' => 'Strategy Deck 2027',
            'subtitle' => 'Modular Widget Deck',
            'status' => 'final',
            'theme_color' => '#F6821F',
            'period_type' => 'yearly',
            'period_start' => '2027-01-01',
            'period_end' => '2027-12-31',
            'sections' => $sections,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $deck = StrategyDeck::query()->firstOrFail();
        $this->assertSame('#f6821f', $deck->theme_color);
        $this->assertSame('<p>Brand skincare lokal</p>', $deck->sections[0]['widgets'][1]['data']['html']);
        $this->assertSame([$idea->id], $deck->sections[1]['widgets'][0]['data']['idea_ids']);
        $this->assertSame([$plan->id], $deck->sections[1]['widgets'][0]['data']['content_plan_ids']);

        // Present resolves all brandData
        $this->actingAs($user)->get("/strategy-decks/{$deck->id}/present")->assertInertia(fn (Assert $p) => $p
            ->component('StrategyDecks/Present')
            ->where('deck.title', 'Strategy Deck 2027')
            ->has("brandData.ideas.{$idea->id}")
            ->has("brandData.contentPlans.{$plan->id}")
            ->has("brandData.knowledge.{$kb->id}")
            ->has("brandData.products.{$product->id}"));

        // Duplicate & Delete
        $this->actingAs($user)->post("/strategy-decks/{$deck->id}/duplicate")->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, StrategyDeck::query()->count());

        $this->actingAs($user)->delete("/strategy-decks/{$deck->id}")->assertRedirect('/strategy-decks');
        $this->assertSame(1, StrategyDeck::query()->count());
    }

    public function test_user_can_promote_widget_drafts_to_brand_menus(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $other = User::factory()->create(['role' => User::ROLE_USER]);
        $brand = Brand::factory()->create(['created_by' => $user->id]);

        // 1. Promote Idea
        $this->actingAs($user)->postJson('/strategy-decks/promote', [
            'brand_id' => $brand->id,
            'kind' => 'idea',
            'payload' => ['title' => 'Ide Baru dari Deck', 'brief' => '<p>Hook menarik</p>'],
        ])->assertOk()->assertJsonPath('item.title', 'Ide Baru dari Deck');
        $this->assertDatabaseHas('content_ideas', ['brand_id' => $brand->id, 'title' => 'Ide Baru dari Deck']);

        // 2. Promote Knowledge Base
        $this->actingAs($user)->postJson('/strategy-decks/promote', [
            'brand_id' => $brand->id,
            'kind' => 'knowledge',
            'payload' => ['title' => 'Brand Voice 2027', 'category' => 'Tone', 'content' => '<p>Ramah & informatif</p>'],
        ])->assertOk()->assertJsonPath('item.title', 'Brand Voice 2027');
        $this->assertDatabaseHas('brand_knowledge_items', ['brand_id' => $brand->id, 'title' => 'Brand Voice 2027']);

        // 3. Promote Product
        $this->actingAs($user)->postJson('/strategy-decks/promote', [
            'brand_id' => $brand->id,
            'kind' => 'product',
            'payload' => ['name' => 'Serum Vit C', 'type' => 'product', 'price' => 'Rp 149rb', 'usp' => 'Brightening 7 hari', 'description' => 'Ringan'],
        ])->assertOk()->assertJsonPath('item.name', 'Serum Vit C');
        $this->assertDatabaseHas('brand_products', ['brand_id' => $brand->id, 'name' => 'Serum Vit C']);

        // 4. Promote Content Pillar
        $this->actingAs($user)->postJson('/strategy-decks/promote', [
            'brand_id' => $brand->id,
            'kind' => 'pillar',
            'payload' => ['name' => 'Behind The Scene', 'description' => 'Proses produksi'],
        ])->assertOk()->assertJsonPath('item.name', 'Behind The Scene');
        $this->assertSame(1, BrandContentPillar::query()->where('brand_id', $brand->id)->where('name', 'Behind The Scene')->count());

        // Unauthorized user cannot promote to another brand
        $this->actingAs($other)->postJson('/strategy-decks/promote', [
            'brand_id' => $brand->id,
            'kind' => 'idea',
            'payload' => ['title' => 'Hack'],
        ])->assertForbidden();
    }

    public function test_non_superadmin_users_cannot_access_strategy_decks(): void
    {
        $alice = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $bob = User::factory()->create(['role' => User::ROLE_USER]);
        $bobBrand = Brand::factory()->create(['created_by' => $bob->id]);

        $deck = new StrategyDeck([
            'brand_id' => $bobBrand->id,
            'title' => 'Deck Bob',
            'status' => 'draft',
            'period_type' => 'monthly',
            'sections' => [],
        ]);
        $deck->created_by = $bob->id;
        $deck->save();

        $this->actingAs($bob)->get('/strategy-decks')->assertForbidden();
        $this->actingAs($bob)->get('/strategy-decks/create')->assertForbidden();
        $this->actingAs($bob)->get("/strategy-decks/{$deck->id}")->assertForbidden();
        $this->actingAs($bob)->get("/strategy-decks/{$deck->id}/present")->assertForbidden();
        $this->actingAs($bob)->delete("/strategy-decks/{$deck->id}")->assertForbidden();
        $this->actingAs($alice)->get("/strategy-decks/{$deck->id}")->assertOk();
    }
}
