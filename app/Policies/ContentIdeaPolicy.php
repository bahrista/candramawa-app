<?php

namespace App\Policies;

use App\Models\Brand;
use App\Models\ContentIdea;
use App\Models\User;

class ContentIdeaPolicy
{
    public function view(User $user, ContentIdea $contentIdea): bool
    {
        return $user->isSuperadmin()
            || $contentIdea->created_by === $user->id
            || Brand::query()->visibleTo($user)->whereKey($contentIdea->brand_id)->exists();
    }

    public function update(User $user, ContentIdea $contentIdea): bool
    {
        return $user->isSuperadmin()
            || $contentIdea->created_by === $user->id
            || Brand::query()->creatableBy($user)->whereKey($contentIdea->brand_id)->exists();
    }

    public function delete(User $user, ContentIdea $contentIdea): bool
    {
        return $this->update($user, $contentIdea);
    }
}
