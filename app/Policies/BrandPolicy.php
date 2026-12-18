<?php

namespace App\Policies;

use App\Enums\BrandRole;
use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;

/**
 * Brand managers: Superadmin, the brand's creator, its Brand Owners and the members of its agency.
 *   update        edit the brand details and its team
 *   manageAssets  also Content Managers: content pillars, knowledge base, products and services
 *   createContent same group: plan new content for the brand
 *   view          anyone on the brand's team (any role), or involved in one of its content plans
 */
class BrandPolicy
{
    public function view(User $user, Brand $brand): bool
    {
        return $user->isSuperadmin()
            || $brand->created_by === $user->id
            || $brand->hasMember($user)
            || $brand->isManagedByAgencyOf($user)
            || ContentPlan::query()->where('brand_id', $brand->id)->visibleTo($user)->exists();
    }

    public function update(User $user, Brand $brand): bool
    {
        return $user->isSuperadmin()
            || $brand->created_by === $user->id
            || $brand->hasMember($user, BrandRole::BrandOwner)
            || $brand->isManagedByAgencyOf($user);
    }

    /** Deleting (and restoring) a brand: the same people who may edit it. */
    public function delete(User $user, Brand $brand): bool
    {
        return $this->update($user, $brand);
    }

    public function restore(User $user, Brand $brand): bool
    {
        return $this->update($user, $brand);
    }

    /** Removing a brand and all its content for good: Superadmin only. */
    public function forceDelete(User $user, Brand $brand): bool
    {
        return $user->isSuperadmin();
    }

    /** The brand's own S3 credentials: Superadmin only. */
    public function manageStorage(User $user, Brand $brand): bool
    {
        return $user->isSuperadmin();
    }

    public function manageAssets(User $user, Brand $brand): bool
    {
        return $this->update($user, $brand) || $brand->hasMember($user, BrandRole::ContentManager);
    }

    public function createContent(User $user, Brand $brand): bool
    {
        return $this->manageAssets($user, $brand);
    }
}
