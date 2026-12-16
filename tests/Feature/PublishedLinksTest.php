<?php

namespace Tests\Feature;

use App\Enums\BrandRole;
use App\Models\Brand;
use App\Models\BrandMember;
use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublishedLinksTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: User, 2: ContentPlan, 3: string} publisher, content manager, approved plan, first content type */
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

        return [$publisher, $manager, $plan, $plan->contentTypeKeys()[0]];
    }

    public function test_publisher_saves_and_clears_links(): void
    {
        [$publisher, , $plan, $type] = $this->approvedPlan();

        $this->actingAs($publisher)->put("/content-plans/{$plan->id}/published-links", ['links' => [$type => 'https://instagram.com/p/abc']])->assertSessionHasNoErrors();
        $this->assertSame('https://instagram.com/p/abc', $plan->posts()->where('content_type', $type)->first()->published_url);

        $this->actingAs($publisher)->put("/content-plans/{$plan->id}/published-links", ['links' => [$type => '']])->assertSessionHasNoErrors();
        $this->assertNull($plan->posts()->where('content_type', $type)->first()->published_url);
    }

    public function test_rejects_bad_links_and_other_people(): void
    {
        [$publisher, $manager, $plan, $type] = $this->approvedPlan();

        $this->actingAs($publisher)->put("/content-plans/{$plan->id}/published-links", ['links' => [$type => 'javascript:alert(1)']])->assertSessionHasErrors("links.$type");
        $this->actingAs($publisher)->put("/content-plans/{$plan->id}/published-links", ['links' => [$type => 'http://example.com/x']])->assertSessionHasErrors("links.$type");
        $this->actingAs($manager)->put("/content-plans/{$plan->id}/published-links", ['links' => []])->assertForbidden();
    }

    public function test_not_allowed_before_approval(): void
    {
        [$publisher, , $plan] = $this->approvedPlan();
        $plan->forceFill(['status' => 'in_review'])->save();

        $this->actingAs($publisher)->put("/content-plans/{$plan->id}/published-links", ['links' => []])->assertForbidden();
    }
}
