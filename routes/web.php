<?php

use App\Http\Controllers\MonitoringDownloadController;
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

    Volt::route('admin/events', 'admin.events.index')
        ->middleware('permission:events.manage')
        ->name('admin.events.index');

    Volt::route('admin/events/{event}/locations', 'admin.events.locations')
        ->middleware('permission:events.manage')
        ->name('admin.events.locations');

    Volt::route('admin/users', 'admin.users.index')
        ->middleware('permission:users.manage')
        ->name('admin.users.index');

    Volt::route('field-members', 'field-members.index')
        ->middleware('permission:field-members.manage')
        ->name('field-members.index');

    Volt::route('attendances', 'attendances.index')
        ->middleware('permission:attendances.view')
        ->name('attendances.index');

    Volt::route('activities', 'activities.index')
        ->middleware('permission:activities.view')
        ->name('activities.index');

    Volt::route('activities/{activity}', 'activities.show')
        ->middleware('permission:activities.view')
        ->name('activities.show');

    Volt::route('reviews', 'reviews.index')
        ->middleware('permission:activities.review')
        ->name('reviews.index');

    Volt::route('reviews/{activity}', 'reviews.show')
        ->middleware('permission:activities.review')
        ->name('reviews.show');

    Volt::route('monitoring', 'monitoring.index')
        ->middleware('permission:monitoring.view')
        ->name('monitoring.index');

    Route::middleware('permission:monitoring.download')->group(function () {
        Route::get('monitoring/activities/{activity}/berita-acara', [MonitoringDownloadController::class, 'beritaAcara'])
            ->name('monitoring.download.berita-acara');
        Route::get('monitoring/activities/{activity}/zip', [MonitoringDownloadController::class, 'activityZip'])
            ->name('monitoring.download.activity-zip');
        Route::get('monitoring/media/{media}', [MonitoringDownloadController::class, 'media'])
            ->name('monitoring.download.media');
        Route::get('monitoring/attendances/{attendance}/photo', [MonitoringDownloadController::class, 'attendancePhoto'])
            ->name('monitoring.download.attendance-photo');
    });
});

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

require __DIR__.'/auth.php';
