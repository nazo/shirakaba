<?php

namespace App\Http\Controllers;

use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class TaskController
{
    /**
     * @return array<string, mixed>
     */
    public function show(int $task): array
    {
        return Task::query()->findOrFail($task)->only(['id', 'title']);
    }

    /**
     * @return array{id: int, done: bool}
     */
    public function complete(Task $task): array
    {
        $task->done = true;
        $task->save();

        return ['id' => $task->id, 'done' => true];
    }

    /**
     * @return array{id: int, reminded: bool}
     */
    public function remind(Request $request, int $task): array
    {
        DB::transaction(function () use ($request, $task): void {
            $model = Task::query()->findOrFail($task);
            $model->reminded = true;
            $model->save();
            $title = $model->title;
            DB::afterCommit(static fn () => Mail::raw($title, static fn (Message $message) => $message->to('ada@example.com')->subject('Reminder')));
            abort_if($request->query('note') === 'fail', 409);
        });

        return ['id' => $task, 'reminded' => true];
    }
}
