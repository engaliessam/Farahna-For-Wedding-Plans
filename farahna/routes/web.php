<?php

use Illuminate\Support\Facades\Route;

// Controller-backed internally by Laravel and safe to include in route caches.
Route::view('/', 'welcome');
