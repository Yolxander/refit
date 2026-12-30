<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\PostController;
use Illuminate\Support\Facades\Route;

Route::post('/admin/posts', [AdminController::class, 'store']);
Route::delete('/admin/posts/{id}', [AdminController::class, 'destroy']);
Route::post('/admin/notify', [AdminController::class, 'notify']);
Route::get('/posts', [PostController::class, 'index'])->name('posts.index');
Route::get('/ghost', [GhostController::class, 'show']);
Route::resource('/comments', CommentController::class);
