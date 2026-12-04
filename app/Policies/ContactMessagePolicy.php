<?php

namespace App\Policies;

use App\Models\ContactMessage;
use App\Models\User;

class ContactMessagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canEditContent() || $user->canManageAds(); // media buyers work the same messages as leads
    }

    public function view(User $user, ContactMessage $message): bool
    {
        return $user->canEditContent() || $user->canManageAds(); // media buyers work the same messages as leads
    }

    public function create(User $user): bool
    {
        return false;
    } // messages only come from the site form

    public function update(User $user, ContactMessage $message): bool
    {
        return $user->canEditContent() || $user->canManageAds(); // media buyers work the same messages as leads
    }

    public function delete(User $user, ContactMessage $message): bool
    {
        return $user->canEditContent() && $user->isOwner();
    }

    public function deleteAny(User $user): bool
    {
        return $user->canEditContent() && $user->isOwner();
    }
}
