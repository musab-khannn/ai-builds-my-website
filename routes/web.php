<?php

use App\Http\Controllers\BusinessController;
use App\Http\Controllers\EditorController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\ReviewController;
use Illuminate\Support\Facades\Route;

// Builder (owner side)
Route::get('/', [BusinessController::class, 'index'])->name('businesses.index');
Route::get('/businesses/new', [BusinessController::class, 'create'])->name('businesses.create');
Route::post('/businesses', [BusinessController::class, 'store'])->name('businesses.store');
Route::get('/businesses/{business}', [BusinessController::class, 'show'])->name('businesses.show');
Route::delete('/businesses/{business}', [BusinessController::class, 'destroy'])->name('businesses.destroy');
Route::post('/businesses/{business}/research', [BusinessController::class, 'research'])->name('businesses.research');

Route::get('/businesses/{business}/review', [ReviewController::class, 'show'])->name('review.show');
Route::post('/questions/{question}', [ReviewController::class, 'answer'])->name('questions.answer');
Route::post('/facts/{fact}', [ReviewController::class, 'updateFact'])->name('facts.update');
Route::post('/businesses/{business}/facts', [ReviewController::class, 'addFact'])->name('facts.store');
Route::post('/businesses/{business}/facts/confirm-all', [ReviewController::class, 'confirmAll'])->name('facts.confirmAll');

Route::post('/businesses/{business}/generate', [EditorController::class, 'generate'])->name('editor.generate');
Route::get('/businesses/{business}/editor', [EditorController::class, 'show'])->name('editor.show');
Route::get('/businesses/{business}/preview', [EditorController::class, 'preview'])->name('editor.preview');
Route::post('/businesses/{business}/theme', [EditorController::class, 'theme'])->name('editor.theme');
Route::post('/businesses/{business}/publish', [EditorController::class, 'publish'])->name('editor.publish');
Route::post('/businesses/{business}/unpublish', [EditorController::class, 'unpublish'])->name('editor.unpublish');
Route::post('/sections/{section}', [EditorController::class, 'update'])->name('sections.update');
Route::post('/sections/{section}/regenerate', [EditorController::class, 'regenerate'])->name('sections.regenerate');
Route::post('/sections/{section}/toggle', [EditorController::class, 'toggle'])->name('sections.toggle');
Route::post('/sections/{section}/move', [EditorController::class, 'move'])->name('sections.move');

// Public
Route::get('/media/{upload}', [BusinessController::class, 'media'])->name('uploads.show');
Route::get('/s/{slug}', [PublicSiteController::class, 'show'])->name('site.show');
