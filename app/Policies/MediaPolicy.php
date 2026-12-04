<?php

namespace App\Policies;

use App\Models\Media;
use App\Models\User;

class MediaPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canEditContent() || $user->canManageAds(); // ads dashboard uploads landing-page images
    }

    public function view(User $user, Media $media): bool
    {
        return $user->canEditContent() || $user->canManageAds(); // ads dashboard uploads landing-page images
    }

    public function create(User $user): bool
    {
        return $user->canEditContent() || $user->canManageAds(); // ads dashboard uploads landing-page images
    }

    public function update(User $user, Media $media): bool
    {
        return $user->canEditContent() || $user->canManageAds(); // ads dashboard uploads landing-page images
    }

    /** Only the owner deletes files, and only files no page, project or setting uses (checked in the action). */
    public function delete(User $user, Media $media): bool
    {
        return $user->canEditContent() && $user->isOwner();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
