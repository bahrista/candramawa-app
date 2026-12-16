<?php

namespace Tests\Feature;

use App\Enums\BrandRole;
use App\Enums\ContentStatus;
use App\Models\Brand;
use App\Models\BrandMember;
use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentPublishTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: User, 2: ContentPlan} publisher, content manager, approved plan */
    private function approvedPlan(): array
    {
        $manager = User::factory()->create();
        $publisher = User::factory()->create();
        $brand = Brand::factory()->create(['created_by' => $manager->id]);
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $manager->id, 'role' => BrandRole::BrandOwner]);
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $publisher->id, 'role' => BrandRole::Publisher]);
        $plan = ContentPlan::factory()->inReview()->withPosts()->create(['content_manager_id' => $manager->id, 'brand_id' => $brand->id, 'publisher_id' => $publisher->id]);
        $plan->approve($manager);
        $plan->save();

        return [$publisher, $manager, $plan];
    }

    public function test_the_plans_publisher_marks_an_approved_plan_as_published_and_can_undo_it(): void
    {
        [$publisher, , $plan] = $this->approvedPlan();

        $this->actingAs($publisher)->post("/content-plans/{$plan->id}/publish")->assertRedirect();
        $plan->refresh();
        $this->assertSame(ContentStatus::Published, $plan->status);
        $this->assertSame($publisher->id, $plan->published_by);
        $this->assertNotNull($plan->published_at);
        $this->assertNotNull($plan->approved_at); // the approval is kept

        $this->post("/content-plans/{$plan->id}/unpublish")->assertRedirect();
        $plan->refresh();
        $this->assertSame(ContentStatus::Approved, $plan->status);
        $this->assertNull($plan->published_at);
    }

    public function test_only_the_publisher_or_a_superadmin_may_publish_and_only_when_approved(): void
    {
        [$publisher, $manager, $plan] = $this->approvedPlan();

        $this->actingAs($manager)->post("/content-plans/{$plan->id}/publish")->assertForbidden(); // runs the plan but is not its publisher
        $this->actingAs(User::factory()->create())->post("/content-plans/{$plan->id}/publish")->assertForbidden();
        $this->assertSame(ContentStatus::Approved, $plan->fresh()->status);

        $this->actingAs(User::factory()->superadmin()->create())->post("/content-plans/{$plan->id}/publish")->assertRedirect();
        $this->assertSame(ContentStatus::Published, $plan->fresh()->status);

        // not approved yet: refused
        $draft = ContentPlan::factory()->create(['publisher_id' => $publisher->id, 'brand_id' => $plan->brand_id, 'content_manager_id' => $manager->id]);
        $this->actingAs($publisher)->post("/content-plans/{$draft->id}/publish")->assertForbidden();
    }

    public function test_a_published_plan_is_read_only(): void
    {
        [$publisher, $manager, $plan] = $this->approvedPlan();
        $this->actingAs($publisher)->post("/content-plans/{$plan->id}/publish");

        $this->actingAs($manager)->get("/content-plans/{$plan->id}")->assertOk()->assertInertia(fn ($p) => $p
            ->where('abilities.editBrief', false)
            ->where('abilities.editPosts', false)
            ->where('abilities.canPublish', false)
            ->where('plan.status', 'published'));
        $this->actingAs($manager)->post("/content-plans/{$plan->id}/revision", ['comment' => 'x'])->assertForbidden();
        $this->assertSame(ContentStatus::Published, $plan->fresh()->status);
    }
}
