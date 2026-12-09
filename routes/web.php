<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\PlaceController;
use App\Http\Controllers\MapController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PhotoController;

// ---- Public site ----------------------------------------------------------
Route::get('/', [MapController::class, 'index'])->name('map');
Route::get('/api/hierarchy', [MapController::class, 'hierarchy'])->name('api.hierarchy');
Route::get('/api/places', [MapController::class, 'places'])->name('api.places');
Route::get('/photo/{id}', [PhotoController::class, 'show'])->whereNumber('id')->name('photo');

// ---- Admin ----------------------------------------------------------------
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('login.attempt');

    Route::middleware(EnsureAdmin::class)->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        // Route::redirect (not a closure) so that `php artisan route:cache` works.
        Route::redirect('/', '/admin/places')->name('home');
        Route::resource('places', PlaceController::class)->except(['show']);
    });
});
