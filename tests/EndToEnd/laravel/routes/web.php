<?php

declare(strict_types=1);

use App\Http\PingController;
use App\Http\TeamController;
use App\Http\UserController;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

Route::resource('users', UserController::class);
Route::apiResource('teams', TeamController::class);
Route::get('/ping', PingController::class);
Route::prefix('admin')->group(function () {
    Route::match(['get', 'post'], 'users/{user}', [UserController::class, 'show']);
    Route::controller(UserController::class)->group(function () {
        Route::get('list', 'index');
    });
    Route::get('time/{user}', fn(User $user) => time());
});
Route::get('/version', function () {
    return getenv('VERSION');
});
Artisan::command('app:clean {path}', function () {
    unlink('/tmp/y');
});
