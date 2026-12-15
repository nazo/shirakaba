<?php

namespace App\Http\Controllers;

use App\Models\Project;

class ProjectController
{
    /**
     * @return array<string, mixed>
     */
    public function show(Project $project): array
    {
        return $project->only(['id', 'title']);
    }
}
