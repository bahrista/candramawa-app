<?php

namespace Tests\Feature;

use App\Enums\BrandRole;
use App\Enums\ContentStatus;
use App\Models\Brand;
use App\Models\BrandContentPillar;
use App\Models\BrandMember;
use App\Models\ContentPlan;
use App\Models\User;
use Database\Seeders\DemoReportSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_content_report_counts_only_what_the_person_can_see(): void
    {
        $brand = Brand::factory()->create();
        $other = Brand::factory()->create();
        $me = User::factory()->create();
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $me->id, 'role' => BrandRole::ContentManager]);
        ContentPlan::factory()->count(2)->create(['brand_id' => $brand->id, 'content_manager_id' => $me->id]);
        ContentPlan::factory()->create(['brand_id' => $other->id]);

        $this->actingAs($me)->get('/reports/content')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Content')
            ->where('report.kpis.total', 2)
            ->has('brands', 1));

        $this->get('/reports/content?brand='.$other->id)->assertInertia(fn (Assert $page) => $page->where('report.kpis.total', 0));
        $this->get('/reports/content?from=nope')->assertSessionHasErrors('from');
        $this->get('/reports')->assertRedirect('/reports/content');
    }

    public function test_team_performance_only_covers_brands_the_person_manages(): void
    {
        $brand = Brand::factory()->create();
        $me = User::factory()->create();
        $crew = User::factory()->create();
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $me->id, 'role' => BrandRole::ContentManager]);
        ContentPlan::factory()->create(['brand_id' => $brand->id, 'content_manager_id' => $me->id, 'multimedia_creator_id' => $crew->id, 'status' => ContentStatus::InProduction]);

        $viewer = User::factory()->create();
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $viewer->id, 'role' => BrandRole::Publisher]);
        $this->actingAs($viewer)->get('/reports/team')->assertOk()->assertInertia(fn (Assert $p) => $p->where('report.summary.plans', 0));

        $this->actingAs($me)->get('/reports/team')->assertInertia(fn (Assert $p) => $p
            ->where('report.summary.plans', 1)
            ->where('report.summary.people', 2));
    }

    public function test_the_reports_work_on_the_big_demo_data(): void
    {
        $admin = User::factory()->superadmin()->create();
        $this->seed(DemoReportSeeder::class);

        $this->actingAs($admin)->get('/reports/content')->assertInertia(fn (Assert $p) => $p
            ->where('report.kpis.total', 68)
            ->where('report.kpis.approved', 49)
            ->where('report.kpis.published', 47)
            ->has('report.types')
            ->has('report.months')
            ->has('report.pillars', 10));

        $this->get('/reports/team')->assertInertia(fn (Assert $p) => $p
            ->where('report.summary.people', 8)
            ->has('report.types')
            ->has('report.people.0.by_type')
            ->where('report.summary.on_time_rate', fn ($v) => $v > 0 && $v < 100));

        $this->get('/reports/content?from=2026-09-01&to=2026-09-30')->assertOk();
    }

    public function test_content_report_counts_a_plan_for_every_assigned_pillar(): void
    {
        $brand = Brand::factory()->create();
        $me = User::factory()->create();
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $me->id, 'role' => BrandRole::ContentManager]);
        $p1 = BrandContentPillar::factory()->create(['brand_id' => $brand->id, 'name' => 'Alpha']);
        $p2 = BrandContentPillar::factory()->create(['brand_id' => $brand->id, 'name' => 'Beta']);

        $plan = ContentPlan::factory()->create([
            'brand_id' => $brand->id,
            'content_manager_id' => $me->id,
            'content_pillar_id' => $p1->id,
            'approved_at' => now(),
        ]);
        $plan->contentPillars()->sync([$p1->id, $p2->id]);

        $this->actingAs($me)->get('/reports/content')->assertInertia(fn (Assert $p) => $p
            ->has('report.pillars', 2)
            ->where('report.pillars.0.total', 1)
            ->where('report.pillars.0.approved', 1)
            ->where('report.pillars.1.total', 1)
            ->where('report.pillars.1.approved', 1));
    }
}
