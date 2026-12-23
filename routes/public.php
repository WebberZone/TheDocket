<?php

use App\Http\Controllers\ManifestController;
use App\Http\Controllers\PublicFeedController;
use App\Http\Controllers\PublicListController;
use Illuminate\Support\Facades\Route;

// Read without signing in: the unguessable token in the address is the only key.
Route::get('l/{token}', PublicListController::class)
    ->where('token', '[A-Za-z0-9]{40}')
    ->middleware('throttle:60,1,public-list')
    ->name('public.list')->middleware('feature:sharing');

Route::get('f/{token}', PublicFeedController::class)
    ->where('token', '[A-Za-z0-9]{40}')
    ->middleware('throttle:60,1,public-feed')
    ->name('public.feed')->middleware('feature:sharing');

Route::get('app.webmanifest', ManifestController::class)->name('manifest');
