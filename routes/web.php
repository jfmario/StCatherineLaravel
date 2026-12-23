<?php

use App\Http\Controllers\CalendarFeedController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\SlackEventController;
use App\Http\Middleware\VerifySlackSignature;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::livewire('music-library', 'pages::music-library')->name('music-library');
Route::livewire('choir-books', 'pages::published-choir-books')->name('choir-books');

Route::livewire('about', 'pages::about')->name('about');

Route::livewire('references/online-resources', 'pages::online-resources')->name('online-resources');

Route::livewire('contact', 'pages::contact')->name('contact');

Route::livewire('calendar', 'pages::calendar')->name('calendar');
Route::livewire('ministries/acts', 'pages::acts-food-pantry')->name('acts');
Route::get('calendar.ics', CalendarFeedController::class)->name('calendar.ics');

Route::livewire('posts', 'pages::posts-index')->name('posts.index');
Route::livewire('posts/{year}/{month}/{day}/{post:slug}', 'pages::show-post')
    ->name('posts.show')
    ->where([
        'year' => '[0-9]{4}',
        'month' => '0[1-9]|1[0-2]',
        'day' => '0[1-9]|[12][0-9]|3[01]',
    ]);

// Called by Slack, not a browser: no session or CSRF token, and the signature is the authentication.
Route::post('webhooks/slack/events', SlackEventController::class)
    ->withoutMiddleware('web')
    ->middleware(VerifySlackSignature::class)
    ->name('slack.events');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
    Route::livewire('admin/assistant', 'pages::assistant')->name('admin.assistant');
    Route::livewire('invitations/create', 'pages::invite-user')->name('invitations.create');
    Route::livewire('admin/permissions', 'pages::manage-permissions')->name('admin.permissions');
    Route::livewire('admin/text-library', 'pages::text-library')->name('admin.text-library');
    Route::livewire('admin/choir-books', 'pages::choir-books')->name('admin.choir-books');
    Route::livewire('admin/congregation-booklets', 'pages::congregation-booklets')->name('admin.congregation-booklets');
    Route::livewire('admin/posts', 'pages::manage-posts')->name('admin.posts');
    Route::livewire('admin/posts/create', 'pages::edit-post')->name('posts.create');
    Route::livewire('admin/posts/{post}/edit', 'pages::edit-post')->name('posts.edit');
    Route::livewire('admin/pages', 'pages::manage-pages')->name('admin.pages');
    Route::livewire('admin/food-pantry', 'pages::manage-food-pantry')->name('admin.food-pantry');
    Route::livewire('admin/pages/create', 'pages::edit-page')->name('admin.pages.create');
    Route::livewire('admin/pages/{page}/edit', 'pages::edit-page')->name('admin.pages.edit');
});

Route::middleware(['guest', 'signed'])->group(function () {
    Route::livewire('invitations/{invitation}/accept', 'pages::accept-invitation')->name('invitations.accept');
});

require __DIR__.'/settings.php';
