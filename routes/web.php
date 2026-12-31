<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\BrowseController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SharingController;
use App\Http\Controllers\UploadController;
use App\Http\Controllers\VersionController;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => match (true) {
    auth()->check() => redirect()->route('drive'),
    User::query()->doesntExist() => redirect()->route('register'),
    default => Inertia::render('Welcome', ['demo' => config('almirah.demo')]),
})->name('home');

Route::post('locale', [SettingsController::class, 'locale']);

Route::middleware('guest')->group(function () {
    Route::get('login', [SessionController::class, 'create'])->name('login');
    Route::post('login', [SessionController::class, 'store'])->middleware('throttle:30,1');
    Route::get('two-factor', [SessionController::class, 'challenge'])->name('two-factor');
    Route::post('two-factor', [SessionController::class, 'verify'])->middleware('throttle:30,1');
    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store'])->middleware('throttle:10,1');
    Route::get('forgot-password', [PasswordController::class, 'forgot'])->name('password.request');
    Route::post('forgot-password', [PasswordController::class, 'send'])->middleware('throttle:5,1');
    Route::get('reset-password/{token}', [PasswordController::class, 'edit'])->name('password.reset');
    Route::post('reset-password', [PasswordController::class, 'update'])->middleware('throttle:10,1');
});

// Open to visitors, who see what a link allows
Route::controller(BrowseController::class)->group(function () {
    Route::get('open/{id}', 'open')->name('open');
    Route::get('folders/{id}', 'folder')->name('folder');
    Route::get('files/{id}', 'file')->name('file');
    Route::post('unlock/{id}', 'unlock')->middleware('throttle:10,1');
});
Route::controller(ItemController::class)->group(function () {
    Route::get('items/{id}/download', 'download')->name('download');
    Route::get('items/{id}/content', 'content')->name('content');
    Route::get('items/{id}/thumbnail', 'thumbnail')->name('thumbnail');
    Route::get('download', 'downloadMany');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [SessionController::class, 'destroy'])->name('logout');

    Route::controller(BrowseController::class)->group(function () {
        foreach (['drive', 'recent', 'starred', 'shared', 'trash', 'storage', 'search'] as $view) {
            Route::get($view, $view)->name($view);
        }
    });

    Route::controller(ItemController::class)->group(function () {
        Route::get('choose-folder', 'folders');
        Route::post('folders', 'createFolder');
        Route::delete('trash', 'emptyTrash');
        Route::post('items/move', 'move');
        Route::post('items/copy', 'copy');
        Route::post('items/trash', 'trash');
        Route::post('items/restore', 'restore');
        Route::post('items/delete', 'destroy');
        Route::post('items/star', 'star');
        Route::post('items/leave', 'leave');
        Route::get('items/{id}', 'show');
        Route::patch('items/{id}', 'update');
    });

    Route::controller(SharingController::class)->group(function () {
        Route::get('people', 'suggest');
        Route::post('items/{id}/people', 'people')->middleware('throttle:60,1');
        Route::put('items/{id}/link', 'link');
        Route::patch('permissions/{permission}', 'update');
        Route::delete('permissions/{permission}', 'destroy');
    });

    Route::controller(CommentController::class)->group(function () {
        Route::get('items/{id}/comments', 'index');
        Route::post('items/{id}/comments', 'store');
        Route::patch('comments/{comment}', 'update');
        Route::delete('comments/{comment}', 'destroy');
    });

    Route::controller(VersionController::class)->prefix('items/{id}/versions/{version}')->whereNumber('version')->group(function () {
        Route::get('/', 'download');
        Route::post('restore', 'restore');
        Route::patch('/', 'update');
        Route::delete('/', 'destroy');
    });

    Route::controller(UploadController::class)->group(function () {
        Route::post('uploads', 'store');
        Route::get('uploads/{id}', 'show');
        Route::put('uploads/{id}', 'append');
        Route::delete('uploads/{id}', 'destroy');
    });

    Route::controller(SettingsController::class)->prefix('settings')->group(function () {
        Route::get('/', 'show')->name('settings');
        Route::put('profile', 'profile');
        Route::put('password', 'password')->middleware('throttle:10,1');
        Route::post('two-factor', 'twoFactorBegin')->middleware('throttle:10,1');
        Route::put('two-factor', 'twoFactorConfirm')->middleware('throttle:10,1');
        Route::delete('two-factor', 'twoFactorOff')->middleware('throttle:10,1');
        Route::post('tokens', 'createToken');
        Route::delete('tokens/{token}', 'deleteToken')->whereNumber('token');
    });

    Route::controller(AdminController::class)->prefix('admin')->middleware('can:administer')->group(function () {
        Route::get('/', 'show')->name('admin');
        Route::post('invitations', 'invite')->middleware('throttle:60,1');
        Route::patch('users/{user}', 'update');
        Route::put('settings', 'settings');
    });
});
