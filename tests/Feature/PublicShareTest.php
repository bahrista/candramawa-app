<?php

namespace Tests\Feature;

use App\Enums\BrandRole;
use App\Models\Brand;
use App\Models\BrandMember;
use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicShareTest extends TestCase
{
    use RefreshDatabase;

    private function plan(): array
    {
        $manager = User::factory()->create();
        $brand = Brand::factory()->create(['created_by' => $manager->id]);
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $manager->id, 'role' => BrandRole::BrandOwner]);
        $plan = ContentPlan::factory()->inReview()->withPosts()->create(['content_manager_id' => $manager->id, 'brand_id' => $brand->id]);

        return [$manager, $plan];
    }

    public function test_team_creates_link_and_guests_can_open_it(): void
    {
        [$manager, $plan] = $this->plan();

        $this->actingAs($manager)->post("/content-plans/{$plan->id}/public-link")->assertSessionHasNoErrors();
        $token = $plan->fresh()->share_token;
        $this->assertSame(40, strlen($token));

        auth()->logout();
        $this->get("/s/{$token}")->assertOk()->assertInertia(fn ($page) => $page
            ->component('Public/Share')
            ->where('title', $plan->title)
            ->missing('plan')
            ->has('types'));
    }

    public function test_unknown_token_and_drafts_are_not_found(): void
    {
        [$manager, $plan] = $this->plan();
        $this->get('/s/'.str_repeat('a', 40))->assertNotFound();
        $this->get('/s/short')->assertNotFound();

        $plan->forceFill(['share_token' => str_repeat('b', 40), 'status' => 'draft'])->save();
        $this->get('/s/'.str_repeat('b', 40))->assertNotFound();
    }

    public function test_turning_off_stops_access_and_outsiders_cannot_toggle(): void
    {
        [$manager, $plan] = $this->plan();
        $this->actingAs($manager)->post("/content-plans/{$plan->id}/public-link");
        $token = $plan->fresh()->share_token;

        $this->actingAs($manager)->delete("/content-plans/{$plan->id}/public-link")->assertSessionHasNoErrors();
        $this->assertNull($plan->fresh()->share_token);
        $this->get("/s/{$token}")->assertNotFound();

        $this->actingAs(User::factory()->create())->post("/content-plans/{$plan->id}/public-link")->assertForbidden();
    }

    public function test_media_route_only_serves_photos_the_plan_uses(): void
    {
        [, $plan] = $this->plan();
        $plan->forceFill(['share_token' => str_repeat('c', 40)])->save();

        $this->get('/s/'.str_repeat('c', 40).'/media/'.str_repeat('z', 40).'.jpg')->assertNotFound();
    }
}
