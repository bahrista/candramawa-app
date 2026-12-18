<?php

namespace App\Notifications;

use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Notifications\Notification;

/** Tells the production team that a plan was sent back with a revision request. */
class RevisionRequested extends Notification
{
    public function __construct(public ContentPlan $plan, public User $by, public string $comment) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'revision',
            'plan_id' => $this->plan->id,
            'title' => $this->plan->title,
            'by' => $this->by->name,
            'text' => "{$this->by->name} requested a revision on “{$this->plan->title}”",
            'comment' => mb_strimwidth($this->comment, 0, 160, '…'),
            'url' => route('content-plans.show', ['contentPlan' => $this->plan, 'view' => 'production'], false),
        ];
    }
}
