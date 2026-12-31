<?php

/*
 * The Google Drive API v3, as far as it makes sense here. Client libraries of Google work with it
 * when their address is changed to that of this server.
 */

use App\Http\Controllers\Api\CommentController;
use App\Http\Controllers\Api\FileController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\UploadController;
use Illuminate\Support\Facades\Route;

Route::prefix('drive/v3')->group(function () {
    Route::get('about', [FileController::class, 'about']);

    Route::controller(FileController::class)->prefix('files')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('generateIds', 'generateIds');
        Route::delete('trash', 'emptyTrash');
        Route::get('{id}', 'show');
        Route::patch('{id}', 'update');
        Route::delete('{id}', 'destroy');
        Route::post('{id}/copy', 'copy');
        Route::get('{id}/export', 'export');
        Route::get('{id}/revisions', 'revisions');
        Route::get('{id}/revisions/{revision}', 'revisionShow');
        Route::patch('{id}/revisions/{revision}', 'revisionUpdate');
        Route::delete('{id}/revisions/{revision}', 'revisionDestroy');
    });

    Route::controller(PermissionController::class)->prefix('files/{id}/permissions')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('{permission}', 'show');
        Route::patch('{permission}', 'update');
        Route::delete('{permission}', 'destroy');
    });

    Route::controller(CommentController::class)->prefix('files/{id}/comments')->whereNumber('comment')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('{comment}', 'show');
        Route::patch('{comment}', 'update');
        Route::delete('{comment}', 'destroy');
        Route::post('{comment}/replies', 'reply');
    });
});

Route::controller(UploadController::class)->prefix('upload/drive/v3/files')->group(function () {
    Route::post('/', 'store');
    Route::put('/', 'piece');
    Route::match(['patch', 'put'], '{id}', 'update');
});
