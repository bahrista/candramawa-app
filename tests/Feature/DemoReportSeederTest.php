<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Models\ContentPlan;
use App\Models\ContentPlanRevision;
use App\Models\User;
use Database\Seeders\DemoReportSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoReportSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_report_seeder_makes_a_big_data_set_and_can_run_twice(): void
    {
        $admin = User::factory()->superadmin()->create();

        $this->seed(DemoReportSeeder::class);
        $plans = ContentPlan::query()->count();
        $revisions = ContentPlanRevision::query()->count();
        $users = User::query()->count();
        $this->seed(DemoReportSeeder::class);

        $this->assertGreaterThan(60, $plans);
        $this->assertSame($plans, ContentPlan::query()->count());
        $this->assertSame($revisions, ContentPlanRevision::query()->count());
        $this->assertSame($users, User::query()->count());
        $this->assertGreaterThan(0, $revisions);

        foreach (ContentStatus::cases() as $status) {
            $this->assertGreaterThan(0, ContentPlan::query()->where('status', $status)->count(), $status->value);
        }
        $this->assertSame(0, ContentPlan::query()->where('status', ContentStatus::Approved)->whereNull('approved_at')->count());
        $this->assertSame(0, ContentPlan::query()->doesntHave('posts')->count());

        $this->actingAs($admin)->get('/content-plans')->assertOk();
        $this->get('/content-plans?view=calendar&month=2026-09')->assertOk();
        $this->get('/content-plans/'.ContentPlan::query()->where('status', ContentStatus::InReview)->value('id').'?view=approval')->assertOk();
    }
}
