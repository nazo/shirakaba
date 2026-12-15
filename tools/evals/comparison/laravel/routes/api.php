<?php

use App\Http\Controllers\GreetingController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/greet', GreetingController::class);
Route::get('/projects/{project}', [ProjectController::class, 'show'])
    ->middleware('auth')
    ->can('view', 'project');
Route::get('/users/1', [UserController::class, 'show'])
    ->middleware('auth');
