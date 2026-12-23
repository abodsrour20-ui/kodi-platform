<?php

namespace App\Policies;

use App\Models\Child;
use App\Models\User;

class ChildPolicy
{
    public function view(User $user, Child $child): bool
    {
        return $user->isParent()
            && $user->children()->whereKey($child->getKey())->exists();
    }

    public function update(User $user, Child $child): bool
    {
        return $this->view($user, $child);
    }
}
