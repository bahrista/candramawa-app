<?php

namespace App\Policies;

use App\Enums\BrandRole;
use App\Enums\ContentStatus;
use App\Models\ContentPlan;
use App\Models\User;

/**
 * Draft: only the content manager (the creator) and Superadmin can see and change it.
 * Once submitted, the brand's creator and Brand Owners can review and manage it, assigned
 * people can see it (and fill in the post details while it is in production), and every
 * member of the brand's team can see it.
 */
class ContentPlanPolicy
{
    /** Full control: Superadmin, the content manager, and (after draft) the brand's reviewers. */
    public function manage(User $user, ContentPlan $plan): bool
    {
        return $plan->isManagedBy($user) || $plan->isReviewedBy($user);
    }

    public function view(User $user, ContentPlan $plan): bool
    {
        if ($this->manage($user, $plan)) {
            return true;
        }

        return $plan->status !== ContentStatus::Draft
            && ($plan->isAssignee($user) || $plan->brand->hasMember($user));
    }

    public function editBrief(User $user, ContentPlan $plan): bool
    {
        if ($plan->status === ContentStatus::Published) {
            return $this->canEditPublished($user, $plan);
        }

        return $this->manage($user, $plan);
    }

    /** Administrators (Superadmin), Brand Owners and the plan's Content Owner may reassign the Content Manager. */
    public function changeContentManager(User $user, ContentPlan $plan): bool
    {
        return $this->editBrief($user, $plan);
    }

    public function editPosts(User $user, ContentPlan $plan): bool
    {
        if ($plan->status === ContentStatus::Published) {
            return $this->canEditPublished($user, $plan);
        }

        return $this->manage($user, $plan)
            || ($plan->isAssignee($user) && $plan->status === ContentStatus::InProduction);
    }

    /** Only drafts can be deleted, and only by their manager. */
    public function delete(User $user, ContentPlan $plan): bool
    {
        return $plan->status === ContentStatus::Draft && $plan->isManagedBy($user);
    }

    /** Approving is for the people who run the plan, and only while it waits for review. */
    public function approve(User $user, ContentPlan $plan): bool
    {
        return $this->view($user, $plan)
            && $this->manage($user, $plan)
            && $plan->status === ContentStatus::InReview;
    }

    /** Marking as Published (and undoing it) is the job of the plan's own Publisher; a Superadmin can step in. */
    public function publish(User $user, ContentPlan $plan): bool
    {
        return $plan->status === ContentStatus::Approved && $this->publisherOrAdmin($user, $plan) && $this->view($user, $plan);
    }

    public function unpublish(User $user, ContentPlan $plan): bool
    {
        return $plan->status === ContentStatus::Published && $this->publisherOrAdmin($user, $plan) && $this->view($user, $plan);
    }

    /** The publisher adds the links to the live posts once the plan is approved (and keeps them after Published). */
    public function publishLinks(User $user, ContentPlan $plan): bool
    {
        if (! $this->view($user, $plan)) {
            return false;
        }

        if ($plan->status === ContentStatus::Published && $this->canEditPublished($user, $plan)) {
            return true;
        }

        return in_array($plan->status, [ContentStatus::Approved, ContentStatus::Published], true)
            && $this->publisherOrAdmin($user, $plan);
    }

    /** Administrators (Superadmin) and the brand's owners may still edit content after it is published. */
    private function canEditPublished(User $user, ContentPlan $plan): bool
    {
        return $user->isSuperadmin()
            || $plan->brand->created_by === $user->id
            || $plan->brand->hasMember($user, BrandRole::BrandOwner);
    }

    private function publisherOrAdmin(User $user, ContentPlan $plan): bool
    {
        return $user->isSuperadmin() || $plan->publisher_id === $user->id;
    }

    /** May this user press this button on this plan right now? */
    public function perform(User $user, ContentPlan $plan, string $action): bool
    {
        if (! $this->view($user, $plan)) {
            return false;
        }

        $manages = $this->manage($user, $plan);

        return match ($action) {
            'save' => $this->editPosts($user, $plan),
            'production' => $manages && $plan->status === ContentStatus::Draft,
            'review' => ($manages && in_array($plan->status, [ContentStatus::Draft, ContentStatus::InProduction], true))
                || ($plan->isAssignee($user) && $plan->status === ContentStatus::InProduction),
            'revise' => $manages && in_array($plan->status, [ContentStatus::InReview, ContentStatus::Approved], true),
            default => false,
        };
    }
}
