<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Campaigns, landing pages and campaign links: everything in the ads dashboard is for media buyers and the owner. */
class AdsPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageAds();
    }

    public function view(User $user, Model $model): bool
    {
        return $user->canManageAds();
    }

    public function create(User $user): bool
    {
        return $user->canManageAds();
    }

    public function update(User $user, Model $model): bool
    {
        return $user->canManageAds();
    }

    public function delete(User $user, Model $model): bool
    {
        return $user->canManageAds();
    }

    public function deleteAny(User $user): bool
    {
        return $user->canManageAds();
    }
}
