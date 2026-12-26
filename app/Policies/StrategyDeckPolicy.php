<?php

namespace App\Policies;

use App\Models\Brand;
use App\Models\StrategyDeck;
use App\Models\User;

class StrategyDeckPolicy
{
    public function view(User $user, StrategyDeck $strategyDeck): bool
    {
        return $user->isSuperadmin()
            || $strategyDeck->created_by === $user->id
            || Brand::query()->visibleTo($user)->whereKey($strategyDeck->brand_id)->exists();
    }

    public function update(User $user, StrategyDeck $strategyDeck): bool
    {
        return $user->isSuperadmin()
            || $strategyDeck->created_by === $user->id
            || Brand::query()->creatableBy($user)->whereKey($strategyDeck->brand_id)->exists();
    }

    public function delete(User $user, StrategyDeck $strategyDeck): bool
    {
        return $this->update($user, $strategyDeck);
    }
}
