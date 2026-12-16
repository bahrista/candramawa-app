<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Models\ActivityLog;
use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;
use App\Notifications\NewRegistration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ActivityDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->superadmin()->create();
    }

    public function test_login_and_user_actions_are_logged(): void
    {
        $admin = User::factory()->superadmin()->create(['username' => 'boss', 'password' => 'secret123']);
        $this->post('/login', ['username' => 'boss', 'password' => 'secret123']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'login', 'user_id' => $admin->id]);

        $this->post('/users', ['name' => 'Ani', 'username' => 'ani', 'email' => 'ani@x.test', 'role' => 'user', 'password' => 'secret123']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'user.created', 'description' => 'Created user ani']);

        $this->assertSame(0, ActivityLog::where('description', 'like', '%secret123%')->count());
    }

    public function test_brand_and_content_plan_changes_are_logged_by_the_observer(): void
    {
        $brand = Brand::factory()->create(['name' => 'Kopi Kita']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'brand.created', 'description' => 'Created brand “Kopi Kita”']);

        $plan = ContentPlan::factory()->create(['brand_id' => $brand->id, 'title' => 'Launch']);
        $plan->status = ContentStatus::InReview;
        $plan->save();
        $this->assertDatabaseHas('activity_logs', ['action' => 'content_plan.status', 'description' => 'Moved plan “Launch” to In Review']);
    }

    public function test_only_superadmin_sees_the_activity_log_and_it_filters(): void
    {
        $this->actingAs(User::factory()->create())->get('/settings/activity')->assertForbidden();

        $this->actingAs($this->admin());
        \App\Support\ActivityLog::record('brand.created', 'Created brand “A”');
        \App\Support\ActivityLog::record('user.created', 'Created user x');

        $this->get('/settings/activity')->assertOk()->assertInertia(fn ($p) => $p->has('entries.data', 2));
        $this->get('/settings/activity?type=brand')->assertInertia(fn ($p) => $p->has('entries.data', 1)->where('entries.data.0.action', 'brand.created'));
    }

    public function test_registration_notifies_active_superadmins_with_email_and_is_logged(): void
    {
        Notification::fake();
        $withEmail = User::factory()->superadmin()->create(['email' => 'a@candramawa.co.id']);
        User::factory()->superadmin()->create(['email' => null]);
        User::factory()->superadmin()->inactive()->create(['email' => 'off@candramawa.co.id']);

        $this->post('/register', ['name' => 'Budi', 'username' => 'budi', 'email' => 'b@x.test', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
            ->assertRedirect('/login');

        Notification::assertSentTo($withEmail, NewRegistration::class);
        Notification::assertCount(1);
        $this->assertDatabaseHas('activity_logs', ['action' => 'registration.received', 'user_id' => null]);
    }

    public function test_registration_still_succeeds_when_mail_fails(): void
    {
        $admin = User::factory()->superadmin()->create(['email' => 'a@candramawa.co.id']);
        Notification::shouldReceive('send')->andThrow(new \RuntimeException('smtp down'));

        $this->post('/register', ['name' => 'Budi', 'username' => 'budi', 'email' => 'b@x.test', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
            ->assertRedirect('/login');
        $this->assertDatabaseHas('users', ['username' => 'budi', 'approval_status' => 'pending']);
        $this->assertNotNull($admin);
    }

    public function test_pending_count_is_shared_only_with_superadmins(): void
    {
        User::factory()->pending()->count(2)->create();

        $this->actingAs($this->admin())->get('/')->assertInertia(fn ($p) => $p->where('pendingRegistrations', 2)->where('admin.pending', 2));
        $this->actingAs(User::factory()->create())->get('/')->assertInertia(fn ($p) => $p->where('pendingRegistrations', 0)->where('admin', null));
    }

    public function test_dashboard_counts_only_what_the_person_may_see(): void
    {
        $me = User::factory()->create();
        $brand = Brand::factory()->create(['created_by' => $me->id]);
        ContentPlan::factory()->create(['brand_id' => $brand->id, 'content_manager_id' => $me->id, 'deadline_at' => now()->subDay(), 'publish_at' => now()->addDays(30)]);
        ContentPlan::factory()->create(['brand_id' => $brand->id, 'content_manager_id' => $me->id, 'publish_at' => now()->addDays(2)]);
        ContentPlan::factory()->create(); // someone else's draft

        $this->actingAs($me)->get('/')->assertInertia(fn ($p) => $p
            ->where('stats.plans', 2)->where('stats.overdue', 1)->where('stats.this_week', 1)->where('stats.brands', 1)
            ->has('upcoming', 2));
    }
}
