<?php

namespace Tests\Feature;

use App\Enums\BrandRole;
use App\Models\Brand;
use App\Models\BrandMember;
use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentCalendarTest extends TestCase
{
    use RefreshDatabase;

    private function setUpUser(): array
    {
        $me = User::factory()->create();
        $brand = Brand::factory()->create(['created_by' => $me->id]);
        BrandMember::create(['brand_id' => $brand->id, 'user_id' => $me->id, 'role' => BrandRole::BrandOwner]);

        return [$me, $brand];
    }

    public function test_the_list_stays_the_default_and_has_no_calendar_data(): void
    {
        [$me] = $this->setUpUser();

        $this->actingAs($me)->get('/content-plans')->assertInertia(fn ($p) => $p
            ->where('filters.view', 'list')->where('calendar', null)->has('plans.data'));
    }

    public function test_the_calendar_shows_one_month_in_the_content_time_zone_with_undated_plans_apart(): void
    {
        [$me, $brand] = $this->setUpUser();
        $make = fn (string $title, ?string $at) => ContentPlan::factory()->withPosts(['instagram_single'])->create([
            'content_manager_id' => $me->id, 'brand_id' => $brand->id, 'title' => $title, 'publish_at' => $at,
        ]);

        $make('Early', '2026-12-01 03:00:00');            // 10:00 WIB on 1 Dec
        $make('Late', '2026-12-31 16:30:00');             // 23:30 WIB on 31 Dec
        $make('Next month by WIB', '2026-12-31 17:30:00'); // 00:30 WIB on 1 Jan
        $make('Other month', '2026-11-15 03:00:00');
        $make('Unscheduled', null);

        $this->actingAs($me)->get('/content-plans?view=calendar&month=2026-12')->assertInertia(fn ($p) => $p
            ->where('filters.view', 'calendar')->where('plans', null)
            ->where('calendar.month', '2026-12')->where('calendar.label', 'December 2026')
            ->where('calendar.prev', '2026-11')->where('calendar.next', '2027-01')
            ->has('calendar.plans', 2)
            ->where('calendar.plans.0.title', 'Early')->where('calendar.plans.0.publish_date', '2026-12-01')->where('calendar.plans.0.publish_time', '10:00')
            ->where('calendar.plans.1.title', 'Late')->where('calendar.plans.1.publish_date', '2026-12-31')
            ->has('calendar.undated', 1)->where('calendar.undated.0.title', 'Unscheduled'));

        $this->get('/content-plans?view=calendar&month=2027-01')->assertInertia(fn ($p) => $p
            ->has('calendar.plans', 1)->where('calendar.plans.0.title', 'Next month by WIB')->where('calendar.plans.0.publish_date', '2027-01-01'));
    }

    public function test_calendar_respects_filters_and_access_and_a_bad_month(): void
    {
        [$me, $brand] = $this->setUpUser();
        ContentPlan::factory()->inReview()->create(['content_manager_id' => $me->id, 'brand_id' => $brand->id, 'title' => 'Mine', 'publish_at' => '2026-12-10 03:00:00']);
        ContentPlan::factory()->create(['content_manager_id' => $me->id, 'brand_id' => $brand->id, 'title' => 'My draft', 'publish_at' => '2026-12-11 03:00:00']);
        ContentPlan::factory()->inProduction()->create(['title' => 'Not visible', 'publish_at' => '2026-12-12 03:00:00']);

        $this->actingAs($me)->get('/content-plans?view=calendar&month=2026-12&status=in_review')->assertInertia(fn ($p) => $p
            ->has('calendar.plans', 1)->where('calendar.plans.0.title', 'Mine'));
        $this->get('/content-plans?view=calendar&month=2026-12')->assertInertia(fn ($p) => $p->has('calendar.plans', 2));

        $this->get('/content-plans?view=calendar&month=nonsense')->assertInertia(fn ($p) => $p
            ->where('calendar.month', now(config('content.timezone'))->format('Y-m')));
        $this->get('/content-plans?view=weird')->assertInertia(fn ($p) => $p->where('filters.view', 'list')->has('plans.data'));
    }
}
