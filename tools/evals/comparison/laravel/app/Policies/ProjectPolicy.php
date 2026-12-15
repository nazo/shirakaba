<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ProjectPolicy
{
    public function view(User $user, Project $project): Response
    {
        return $project->tenant_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
