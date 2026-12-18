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

class ContentApprovalTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Brand, 2: ContentPlan} manager, brand, plan in review */
    private function setUpPlan(): array
    {
        $manager = User::factory()->create();
        $brand = Brand::factory()->create(['created_by' => $manager->id]);
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $manager->id, 'role' => BrandRole::BrandOwner]);
        $plan = ContentPlan::factory()->inReview()->withPosts()->create(['content_manager_id' => $manager->id, 'brand_id' => $brand->id]);

        return [$manager, $brand, $plan];
    }

    public function test_the_content_manager_approves_a_plan_in_review(): void
    {
        [$manager, , $plan] = $this->setUpPlan();

        $this->actingAs($manager)->post("/content-plans/{$plan->id}/approve")->assertRedirect();

        $plan->refresh();
        $this->assertSame(ContentStatus::Approved, $plan->status);
        $this->assertSame($manager->id, $plan->approved_by);
        $this->assertNotNull($plan->approved_at);
    }

    public function test_only_people_who_run_the_plan_may_approve(): void
    {
        [, $brand, $plan] = $this->setUpPlan();
        $publisher = User::factory()->create();
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $publisher->id, 'role' => BrandRole::Publisher]);
        $plan->forceFill(['publisher_id' => $publisher->id])->save();

        $this->actingAs($publisher)->post("/content-plans/{$plan->id}/approve")->assertForbidden();
        $this->actingAs(User::factory()->create())->post("/content-plans/{$plan->id}/approve")->assertForbidden();

        $this->assertSame(ContentStatus::InReview, $plan->fresh()->status);
    }

    public function test_approving_works_only_while_in_review(): void
    {
        [$manager, , $plan] = $this->setUpPlan();
        $plan->forceFill(['status' => ContentStatus::InProduction])->save();

        $this->actingAs($manager)->post("/content-plans/{$plan->id}/approve")->assertForbidden();
    }

    public function test_request_revision_needs_a_comment_and_returns_the_plan_to_production(): void
    {
        [$manager, , $plan] = $this->setUpPlan();

        $this->actingAs($manager)->post("/content-plans/{$plan->id}/revision", ['comment' => '  '])->assertSessionHasErrors('comment');
        $this->assertSame(ContentStatus::InReview, $plan->fresh()->status);

        $this->post("/content-plans/{$plan->id}/revision", ['comment' => 'Use the blue photo'])->assertSessionHasNoErrors();

        $plan->refresh();
        $this->assertSame(ContentStatus::InProduction, $plan->status);
        $this->assertNull($plan->review_submitted_at);
        $this->assertSame('Use the blue photo', $plan->revisions()->first()->comment);
        $this->assertSame($manager->id, $plan->revisions()->first()->user_id);
    }

    public function test_a_revision_request_notifies_the_production_team_and_flags_the_plan(): void
    {
        [$manager, $brand, $plan] = $this->setUpPlan();
        $creator = User::factory()->create();
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $creator->id, 'role' => BrandRole::MultimediaCreator]);
        $plan->forceFill(['multimedia_creator_id' => $creator->id])->save();

        $this->actingAs($manager)->post("/content-plans/{$plan->id}/revision", ['comment' => 'Use the blue photo']);

        $this->assertSame(1, $creator->unreadNotifications()->count());
        $this->assertSame(0, $manager->unreadNotifications()->count());
        $this->assertSame($plan->id, $creator->notifications()->first()->data['plan_id']);

        $this->actingAs($creator)->get('/content-plans')->assertInertia(fn ($p) => $p
            ->where('plans.data.0.needs_revision', true)->where('notifications.unread', 1));

        $id = $creator->notifications()->first()->id;
        $this->get("/notifications/{$id}")->assertRedirect("/content-plans/{$plan->id}?view=production");
        $this->assertSame(0, $creator->unreadNotifications()->count());
    }

    public function test_another_user_cannot_open_my_notification(): void
    {
        [$manager, $brand, $plan] = $this->setUpPlan();
        $creator = User::factory()->create();
        $plan->forceFill(['multimedia_creator_id' => $creator->id])->save();
        $this->actingAs($manager)->post("/content-plans/{$plan->id}/revision", ['comment' => 'x']);
        $id = $creator->notifications()->first()->id;

        $this->actingAs($manager)->get("/notifications/{$id}")->assertNotFound();
    }

    public function test_team_members_can_comment_and_the_others_are_notified(): void
    {
        [$manager, $brand, $plan] = $this->setUpPlan();
        $creator = User::factory()->create();
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $creator->id, 'role' => BrandRole::MultimediaCreator]);
        $plan->forceFill(['multimedia_creator_id' => $creator->id])->save();

        $this->actingAs($manager)->post("/content-plans/{$plan->id}/comments", ['body' => '  '])->assertSessionHasErrors('body');
        $this->post("/content-plans/{$plan->id}/comments", ['body' => 'Please add a CTA'])->assertSessionHasNoErrors();

        $this->assertSame(1, $creator->unreadNotifications()->count());
        $this->assertSame(0, $manager->unreadNotifications()->count());

        $this->actingAs($creator)->get("/content-plans/{$plan->id}?view=comment")->assertInertia(fn ($p) => $p
            ->where('plan.comments.0.text', 'Please add a CTA')->where('plan.comments.0.kind', 'comment'));

        $this->actingAs(User::factory()->create())->post("/content-plans/{$plan->id}/comments", ['body' => 'Hi'])->assertForbidden();
    }

    public function test_an_approved_plan_can_be_sent_back_and_loses_its_approval(): void
    {
        [$manager, , $plan] = $this->setUpPlan();
        $this->actingAs($manager)->post("/content-plans/{$plan->id}/approve");

        $this->post("/content-plans/{$plan->id}/revision", ['comment' => 'Change of plan'])->assertSessionHasNoErrors();

        $plan->refresh();
        $this->assertSame(ContentStatus::InProduction, $plan->status);
        $this->assertNull($plan->approved_at);
        $this->assertNull($plan->approved_by);
    }

    public function test_assignees_cannot_request_a_revision(): void
    {
        [, $brand, $plan] = $this->setUpPlan();
        $copywriter = User::factory()->create();
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $copywriter->id, 'role' => BrandRole::Copywriter]);
        $plan->forceFill(['copywriter_id' => $copywriter->id])->save();

        $this->actingAs($copywriter)->post("/content-plans/{$plan->id}/revision", ['comment' => 'Nope'])->assertForbidden();
    }

    public function test_the_page_tells_who_may_approve_and_carries_the_revision_comment(): void
    {
        [$manager, $brand, $plan] = $this->setUpPlan();
        $viewer = User::factory()->create();
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $viewer->id, 'role' => BrandRole::Publisher]);

        $this->actingAs($viewer)->get("/content-plans/{$plan->id}?view=approval")->assertInertia(fn ($p) => $p
            ->where('view', 'approval')->where('abilities.canApprove', false)->where('abilities.canRequestRevision', false));

        $this->actingAs($manager)->post("/content-plans/{$plan->id}/revision", ['comment' => 'Shorter caption']);
        $this->get("/content-plans/{$plan->id}?view=approval")->assertInertia(fn ($p) => $p
            ->where('plan.revisions.0.comment', 'Shorter caption')->where('plan.revisions.0.by.id', $manager->id));
    }
}
