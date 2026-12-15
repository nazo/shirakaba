<?php

namespace App\Http\Controllers;

use App\Models\Task;

class TaskController
{
    /**
     * @return array<string, mixed>
     */
    public function show(int $task): array
    {
        return Task::query()->findOrFail($task)->only(['id', 'title']);
    }
}
