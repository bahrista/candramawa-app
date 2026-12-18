<?php

namespace App\Notifications;

use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Notifications\Notification;

/** Tells the people on a plan that someone left a comment. */
class PlanCommented extends Notification
{
    public function __construct(public ContentPlan $plan, public User $by, public string $body) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'comment',
            'plan_id' => $this->plan->id,
            'title' => $this->plan->title,
            'by' => $this->by->name,
            'text' => "{$this->by->name} commented on “{$this->plan->title}”",
            'comment' => mb_strimwidth($this->body, 0, 160, '…'),
            'url' => route('content-plans.show', ['contentPlan' => $this->plan, 'view' => 'comment'], false),
        ];
    }
}
