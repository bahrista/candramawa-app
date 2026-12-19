<?php

namespace Tests\Feature;

use App\Enums\BrandRole;
use App\Models\Brand;
use App\Models\BrandMember;
use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function ownerOf(Brand $brand): User
    {
        $user = User::factory()->create();
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $user->id, 'role' => BrandRole::BrandOwner]);

        return $user;
    }

    public function test_a_deleted_brand_and_its_plans_disappear_and_can_be_restored(): void
    {
        $brand = Brand::factory()->create(['name' => 'Acme Studio']);
        $owner = $this->ownerOf($brand);
        $plan = ContentPlan::factory()->create(['brand_id' => $brand->id, 'content_manager_id' => $owner->id]);

        $this->actingAs($owner)->delete("/brands/{$brand->id}")->assertRedirect('/brands');

        $this->assertSoftDeleted($brand);
        $this->assertSame($owner->id, $brand->fresh()?->deleted_by ?? Brand::onlyTrashed()->find($brand->id)->deleted_by);
        $this->get("/brands/{$brand->id}")->assertNotFound();
        $this->get("/content-plans/{$plan->id}")->assertNotFound();
        $this->get('/content-plans')->assertOk()->assertDontSee($plan->title);
        $this->get('/brands/deleted')->assertOk()->assertSee('Acme Studio');

        $this->post("/brands/{$brand->id}/restore")->assertRedirect("/brands/{$brand->id}");
        $this->assertNotSoftDeleted($brand);
        $this->get("/content-plans/{$plan->id}")->assertOk();
    }

    public function test_only_people_who_can_edit_the_brand_may_delete_or_restore_it(): void
    {
        $brand = Brand::factory()->create();
        $stranger = User::factory()->create();
        $member = User::factory()->create();
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $member->id, 'role' => BrandRole::Publisher]);

        $this->actingAs($stranger)->delete("/brands/{$brand->id}")->assertForbidden();
        $this->actingAs($member)->delete("/brands/{$brand->id}")->assertForbidden();

        $brand->delete();
        $this->actingAs($member)->post("/brands/{$brand->id}/restore")->assertForbidden();
        $this->actingAs($member)->get('/brands/deleted')->assertOk()->assertDontSee($brand->name);
    }

    public function test_only_a_superadmin_deletes_for_good_and_it_takes_the_plans_along(): void
    {
        $brand = Brand::factory()->create();
        $owner = $this->ownerOf($brand);
        $plan = ContentPlan::factory()->create(['brand_id' => $brand->id]);
        $plan->posts()->create(['content_type' => 'instagram_single', 'media_links' => [], 'tags' => []]);
        $brand->delete();

        $this->actingAs($owner)->delete("/brands/{$brand->id}/permanent")->assertForbidden();

        $this->actingAs(User::factory()->superadmin()->create())->delete("/brands/{$brand->id}/permanent")->assertRedirect('/brands/deleted');
        $this->assertDatabaseMissing('brands', ['id' => $brand->id]);
        $this->assertDatabaseMissing('content_plans', ['id' => $plan->id]);
        $this->assertDatabaseMissing('content_plan_posts', ['content_plan_id' => $plan->id]);
    }
}
