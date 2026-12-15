<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Models\ContentPlan;
use App\Models\ContentPlanPost;
use App\Models\User;
use Database\Seeders\DemoContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoContentSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_seeder_makes_valid_plans_and_can_run_twice(): void
    {
        $admin = User::factory()->superadmin()->create();

        $this->seed(DemoContentSeeder::class);
        $this->seed(DemoContentSeeder::class);

        $this->assertSame(3, ContentPlan::query()->count());
        $this->assertSame([ContentStatus::Approved, ContentStatus::InProduction, ContentStatus::InReview], ContentPlan::query()->orderBy('status')->get()->pluck('status')->all());

        // every content type of the config is covered by the big plan
        $big = ContentPlan::query()->where('status', ContentStatus::InReview)->first();
        $this->assertCount(13, $big->posts);
        $this->assertSame(2, ContentPlanPost::query()->where('content_type', 'threads_post')->first()->thread ? count(ContentPlanPost::query()->where('content_type', 'threads_post')->first()->thread) : 0);

        $this->actingAs($admin)->get("/content-plans/{$big->id}?view=approval")->assertOk();
    }
}
