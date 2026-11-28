<?php

use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::livewire('music-library', 'pages::music-library')->name('music-library');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
    Route::livewire('invitations/create', 'pages::invite-user')->name('invitations.create');
    Route::livewire('admin/permissions', 'pages::manage-permissions')->name('admin.permissions');
    Route::livewire('admin/text-library', 'pages::text-library')->name('admin.text-library');
    Route::livewire('admin/choir-books', 'pages::choir-books')->name('admin.choir-books');
});

Route::middleware(['guest', 'signed'])->group(function () {
    Route::livewire('invitations/{invitation}/accept', 'pages::accept-invitation')->name('invitations.accept');
});

require __DIR__.'/settings.php';
