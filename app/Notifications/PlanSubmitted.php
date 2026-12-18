<?php

namespace App\Notifications;

use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Notifications\Notification;

/** A plan was submitted to review (for the reviewers) or to production (for the production team). */
class PlanSubmitted extends Notification
{
    public function __construct(public ContentPlan $plan, public User $by, public string $stage) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $review = $this->stage === 'review';

        return [
            'kind' => $review ? 'review' : 'production',
            'plan_id' => $this->plan->id,
            'title' => $this->plan->title,
            'by' => $this->by->name,
            'text' => $review
                ? "“{$this->plan->title}” was submitted to review by {$this->by->name}"
                : "“{$this->plan->title}” was submitted to production by {$this->by->name}",
            'comment' => null,
            'url' => route('content-plans.show', ['contentPlan' => $this->plan, 'view' => $review ? 'approval' : 'production'], false),
        ];
    }
}
