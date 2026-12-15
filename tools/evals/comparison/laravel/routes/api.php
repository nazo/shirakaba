<?php

use App\Http\Controllers\GreetingController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/greet', GreetingController::class);
Route::get('/projects/{project}', [ProjectController::class, 'show'])
    ->middleware('auth')
    ->can('view', 'project');
Route::get('/tasks/{task}', [TaskController::class, 'show'])
    ->middleware('auth');
Route::post('/tasks/{task}/complete', [TaskController::class, 'complete'])
    ->middleware('auth')
    ->can('complete', 'task');
Route::post('/tasks/{task}/remind', [TaskController::class, 'remind'])
    ->middleware('auth');
Route::get('/users/1', [UserController::class, 'show'])
    ->middleware('auth');
