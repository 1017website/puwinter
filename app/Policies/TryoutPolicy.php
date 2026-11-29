<?php

namespace App\Policies;

use App\Models\Tryout;
use App\Models\User;

class TryoutPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Tryout $tryout): bool
    {
        return $tryout->isAccessibleBy($user);
    }

    public function attempt(User $user, Tryout $tryout): bool
    {
        return $tryout->isAccessibleBy($user);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user): bool
    {
        return $user->isAdmin();
    }
}
