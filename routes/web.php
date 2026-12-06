<?php

use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SectionController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ProjectController::class, 'home'])->name('home');
Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');

// The project UUID is the owner's private edit link (no accounts in this prototype).
Route::prefix('p/{project}')->scopeBindings()->group(function () {
    Route::get('/', [ProjectController::class, 'show'])->name('projects.show');
    Route::post('/analyze', [ProjectController::class, 'analyze'])->name('projects.analyze');
    Route::post('/sources', [ProjectController::class, 'addSource'])->name('projects.sources.add');
    Route::post('/sources/{source}/paste', [ProjectController::class, 'pasteSource'])->name('projects.sources.paste');
    Route::post('/candidate', [ProjectController::class, 'chooseCandidate'])->name('projects.candidate');
    Route::post('/facts', [ProjectController::class, 'addFact'])->name('projects.facts.add');
    Route::post('/facts/resolve', [ProjectController::class, 'resolveConflict'])->name('projects.facts.resolve');
    Route::post('/facts/{fact}/{action}', [ProjectController::class, 'factAction'])->whereIn('action', ['confirm', 'reject', 'restore'])->name('projects.facts.action');
    Route::post('/answers', [ProjectController::class, 'answers'])->name('projects.answers');
    Route::post('/generate', [ProjectController::class, 'generate'])->name('projects.generate');
    Route::post('/theme', [ProjectController::class, 'theme'])->name('projects.theme');
    Route::post('/publish', [ProjectController::class, 'publish'])->name('projects.publish');
    Route::post('/unpublish', [ProjectController::class, 'unpublish'])->name('projects.unpublish');
    Route::delete('/', [ProjectController::class, 'destroy'])->name('projects.destroy');

    Route::post('/sections', [SectionController::class, 'add'])->name('sections.add');
    Route::put('/sections/{section}', [SectionController::class, 'update'])->name('sections.update');
    Route::post('/sections/{section}/regenerate', [SectionController::class, 'regenerate'])->name('sections.regenerate');
    Route::post('/sections/{section}/move/{dir}', [SectionController::class, 'move'])->whereIn('dir', ['up', 'down'])->name('sections.move');
    Route::delete('/sections/{section}', [SectionController::class, 'destroy'])->name('sections.destroy');

    Route::get('/preview', [SiteController::class, 'preview'])->name('site.preview');
});

Route::get('/s/{slug}', [SiteController::class, 'show'])->name('site.show');
Route::get('/media/{project}/{source}', [SiteController::class, 'media'])->scopeBindings()->name('site.media');
