<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::view('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    Volt::route('locations', 'locations.index')
        ->middleware('permission:locations.view')
        ->name('locations.index');

    Volt::route('items', 'items.index')
        ->middleware('permission:items.view')
        ->name('items.index');

    Volt::route('users', 'users.index')
        ->middleware('permission:users.manage')
        ->name('users.index');

    Volt::route('movements', 'movements.index')
        ->middleware('permission:movements.view')
        ->name('movements.index');

    Volt::route('movements/create', 'movements.create')
        ->middleware('permission:movements.create')
        ->name('movements.create');
});

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

require __DIR__.'/auth.php';
