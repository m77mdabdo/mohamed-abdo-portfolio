<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Pages, projects and shared lists. Any active staff member edits the draft; deleting is owner-only
 * (deleting is the one change that reaches visitors without a publish step). Publishing uses Gate "publish".
 */
class ContentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canEditContent();
    }

    public function view(User $user, Model $model): bool
    {
        return $user->canEditContent();
    }

    public function create(User $user): bool
    {
        return $user->canEditContent();
    }

    public function update(User $user, Model $model): bool
    {
        return $user->canEditContent();
    }

    public function reorder(User $user): bool
    {
        return $user->canEditContent();
    }

    public function delete(User $user, Model $model): bool
    {
        return $user->canEditContent() && $user->isOwner();
    }

    public function deleteAny(User $user): bool
    {
        return $user->canEditContent() && $user->isOwner();
    }
}
