<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Models\Agency;
use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AgencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_a_superadmin_manages_agencies(): void
    {
        $this->actingAs(User::factory()->create())->get('/agencies')->assertForbidden();

        $admin = User::factory()->superadmin()->create();
        $member = User::factory()->create();
        $brand = Brand::factory()->create();

        $this->actingAs($admin)->post('/agencies', ['name' => ' Studio A ', 'description' => '', 'members' => [$member->id], 'brands' => [$brand->id]])
            ->assertRedirect('/agencies');

        $agency = Agency::firstOrFail();
        $this->assertSame('Studio A', $agency->name);
        $this->assertSame($agency->id, $brand->fresh()->agency_id);
        $this->assertTrue($agency->members->contains($member));

        // Removing the brand from the list detaches it; deleting the agency keeps brands.
        $this->put("/agencies/{$agency->id}", ['name' => 'Studio A', 'members' => [], 'brands' => []])->assertRedirect('/agencies');
        $this->assertNull($brand->fresh()->agency_id);
        $brand->forceFill(['agency_id' => $agency->id])->save();
        $this->delete("/agencies/{$agency->id}");
        $this->assertNotNull(Brand::find($brand->id));
        $this->assertNull($brand->fresh()->agency_id);
    }

    public function test_agency_members_manage_its_brands_and_see_team_performance_across_them(): void
    {
        $agency = Agency::create(['name' => 'Studio A']);
        $b1 = Brand::factory()->create(['agency_id' => $agency->id]);
        $b2 = Brand::factory()->create(['agency_id' => $agency->id]);
        $outside = Brand::factory()->create();
        $me = User::factory()->create();
        $agency->members()->attach($me);
        $crew = User::factory()->create();

        foreach ([$b1, $b2, $outside] as $b) {
            ContentPlan::factory()->create(['brand_id' => $b->id, 'multimedia_creator_id' => $crew->id, 'status' => ContentStatus::InProduction]);
        }

        $this->actingAs($me)->get("/brands/{$b1->id}")->assertOk();
        $this->get("/brands/{$b1->id}/edit")->assertOk();
        $this->get("/brands/{$outside->id}")->assertForbidden();
        $this->get('/brands')->assertInertia(fn (Assert $p) => $p->has('brands.data', 2));

        $this->get('/reports/team')->assertInertia(fn (Assert $p) => $p
            ->where('report.summary.plans', 2)->has('agencies', 1));
        $this->get('/reports/team?agency='.$agency->id)->assertInertia(fn (Assert $p) => $p->where('report.summary.plans', 2));

        $admin = User::factory()->superadmin()->create();
        $this->actingAs($admin)->get('/reports/team?agency='.$agency->id)->assertInertia(fn (Assert $p) => $p->where('report.summary.plans', 2));
        $this->get('/reports/team')->assertInertia(fn (Assert $p) => $p->where('report.summary.plans', 3));
    }

    public function test_the_workspace_narrows_brands_dashboard_and_reports(): void
    {
        $agency = Agency::create(['name' => 'Studio A']);
        $in = Brand::factory()->create(['agency_id' => $agency->id]);
        $alone = Brand::factory()->create();
        $admin = User::factory()->superadmin()->create();
        ContentPlan::factory()->create(['brand_id' => $in->id]);
        ContentPlan::factory()->count(2)->create(['brand_id' => $alone->id]);

        $this->actingAs($admin)->get('/brands')->assertInertia(fn (Assert $p) => $p->has('brands.data', 2)->where('workspace', null));

        $this->post('/workspace', ['type' => 'agency', 'id' => $agency->id])->assertRedirect();
        $this->get('/brands')->assertInertia(fn (Assert $p) => $p->has('brands.data', 1)->where('workspace.name', 'Studio A'));
        $this->get('/reports/team')->assertInertia(fn (Assert $p) => $p->where('report.summary.plans', 1));
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('stats.plans', 1));

        $this->post('/workspace', ['type' => 'brand', 'id' => $alone->id]);
        $this->get('/reports/team')->assertInertia(fn (Assert $p) => $p->where('report.summary.plans', 2));

        // A brand the person cannot see is ignored.
        $other = User::factory()->create();
        $this->actingAs($other)->post('/workspace', ['type' => 'brand', 'id' => $alone->id]);
        $this->get('/brands')->assertInertia(fn (Assert $p) => $p->where('workspace', null));

        $this->post('/workspace', ['type' => 'all']);
        $this->actingAs($admin)->post('/workspace', ['type' => 'all']);
        $this->get('/brands')->assertInertia(fn (Assert $p) => $p->has('brands.data', 2));
    }

    public function test_agency_show_profile_logo_members_attach_brand_and_dashboard_overviews(): void
    {
        Storage::fake('media');
        $admin = User::factory()->superadmin()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $agency = Agency::create(['name' => 'Studio A']);
        $agency->members()->attach($member);
        $brand = Brand::factory()->create(['name' => 'Kopi Kita']);

        // Outsider is forbidden; member and superadmin can view profile & settings tabs
        $this->actingAs($outsider)->get("/agencies/{$agency->id}")->assertForbidden();
        $this->actingAs($member)->get("/agencies/{$agency->id}?tab=settings")
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Agencies/Show')->where('tab', 'settings')->where('canManage', false));

        // Superadmin updates agency profile + logo, streams private logo, updates members, attaches brand
        $this->actingAs($admin)->post("/agencies/{$agency->id}/profile", [
            '_method' => 'put',
            'name' => 'Studio A Plus',
            'description' => 'Creative agency',
            'color' => '#10B981',
            'logo' => UploadedFile::fake()->image('agency.png'),
        ])->assertRedirect("/agencies/{$agency->id}?tab=profile");

        $agency->refresh();
        $this->assertSame('Studio A Plus', $agency->name);
        $this->assertSame('#10b981', $agency->color);
        $this->assertNotNull($agency->logo_path);

        $this->actingAs($member)->get("/agencies/{$agency->id}/logo")->assertOk();
        $this->actingAs($outsider)->get("/agencies/{$agency->id}/logo")->assertForbidden();

        $otherUser = User::factory()->create();
        $this->actingAs($admin)->put("/agencies/{$agency->id}/members", ['members' => [$member->id, $otherUser->id]])
            ->assertSessionHasNoErrors();
        $this->assertCount(2, $agency->fresh()->members);

        $this->actingAs($admin)->post("/agencies/{$agency->id}/brands", ['brand_id' => $brand->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($agency->id, $brand->fresh()->agency_id);

        // Creating a new brand linked to an agency
        $this->actingAs($admin)->post('/brands', [
            'name' => 'Brand Baru',
            'agency_id' => $agency->id,
        ])->assertRedirect();
        $this->assertSame($agency->id, Brand::where('name', 'Brand Baru')->firstOrFail()->agency_id);

        // Dashboard returns agencyOverview in agency workspace and brandOverview in brand workspace
        $this->actingAs($admin)->post('/workspace', ['type' => 'agency', 'id' => $agency->id]);
        $this->get('/')->assertInertia(fn (Assert $p) => $p
            ->where('agencyOverview.id', $agency->id)
            ->where('agencyOverview.brands_count', 2)
            ->where('brandOverview', null));

        $this->actingAs($admin)->post('/workspace', ['type' => 'brand', 'id' => $brand->id]);
        $this->get('/')->assertInertia(fn (Assert $p) => $p
            ->where('brandOverview.id', $brand->id)
            ->where('agencyOverview', null));
    }

    public function test_agency_member_keeps_active_agency_prop_on_brands_index(): void
    {
        $member = User::factory()->create(['role' => User::ROLE_USER]);
        $agency = Agency::create(['name' => 'Studio Member']);
        $agency->members()->attach($member);

        $this->actingAs($member)->post('/workspace', ['type' => 'agency', 'id' => $agency->id])->assertRedirect();

        $this->get('/brands')->assertInertia(fn (Assert $p) => $p
            ->component('Brands/Index')
            ->where('activeAgency.id', $agency->id)
            ->where('activeAgency.name', 'Studio Member'));
    }
}
