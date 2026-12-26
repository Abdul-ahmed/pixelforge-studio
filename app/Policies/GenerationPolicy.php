<?php

namespace App\Policies;

use App\Models\Generation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class GenerationPolicy
{
    /** A 404 rather than a 403, so nobody can learn which ids exist. */
    public function view(User $user, Generation $generation): Response
    {
        return $generation->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
