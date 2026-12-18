<?php

namespace App\Support;

use App\Enums\BrandRole;
use App\Enums\ContentStatus;
use App\Models\BrandMember;
use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** What is waiting on one person: the plans where it is their turn to act. */
class Tasks
{
    public const KINDS = ['produce', 'review', 'publish', 'draft'];

    /** @return Builder<ContentPlan> */
    public static function query(User $user, string $kind): Builder
    {
        $plans = ContentPlan::query();

        return match ($kind) {
            'draft' => $plans->where('status', ContentStatus::Draft->value)->where('content_manager_id', $user->id),
            'produce' => $plans->where('status', ContentStatus::InProduction->value)
                ->where(fn (Builder $q) => $q->where('multimedia_creator_id', $user->id)->orWhere('copywriter_id', $user->id)),
            'review' => $plans->where('status', ContentStatus::InReview->value)
                ->where(fn (Builder $q) => $q->where('content_manager_id', $user->id)
                    ->orWhereIn('brand_id', BrandMember::query()->select('brand_id')->where('user_id', $user->id)->where('role', BrandRole::BrandOwner->value))),
            'publish' => $plans->where('status', ContentStatus::Approved->value)->where('publisher_id', $user->id),
        };
    }

    public static function count(User $user): int
    {
        return collect(self::KINDS)->sum(fn (string $k) => self::query($user, $k)->count());
    }

    /** Everyone who has to review a plan that was just submitted: its content manager and the brand's owners. */
    public static function reviewers(ContentPlan $plan): \Illuminate\Support\Collection
    {
        $ownerIds = BrandMember::query()->where('brand_id', $plan->brand_id)->where('role', BrandRole::BrandOwner->value)->pluck('user_id');

        return User::query()->where('is_active', true)
            ->where(fn (Builder $q) => $q->where('id', $plan->content_manager_id)->orWhereIn('id', $ownerIds))
            ->get();
    }
}
