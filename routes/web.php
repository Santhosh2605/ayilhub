<?php

use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\ClientController;
use App\Http\Controllers\Admin\EnvironmentController;
use App\Http\Controllers\Admin\ProjectTypeController;
use App\Http\Controllers\Admin\RecycleBinController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiagramController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SettingsController;
use App\Http\Middleware\EnsureUserIsAdministrator;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');

    Route::get('diagrams', [DiagramController::class, 'index'])->name('diagrams.index');
    Route::post('diagrams', [DiagramController::class, 'store'])->name('diagrams.store');
    Route::get('diagrams/{diagram}/file', [DiagramController::class, 'file'])->name('diagrams.file');
    Route::get('diagrams/{diagram}/download', [DiagramController::class, 'download'])->name('diagrams.download');
    Route::delete('diagrams/{diagram}', [DiagramController::class, 'destroy'])->name('diagrams.destroy');
    Route::post('diagrams/{diagram}/restore', [DiagramController::class, 'restore'])->name('diagrams.restore');

    Route::get('administration', [AdminController::class, 'index'])
        ->middleware(EnsureUserIsAdministrator::class)
        ->name('admin.index');
    Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('settings/storage', [SettingsController::class, 'updateStoragePath'])
        ->middleware(EnsureUserIsAdministrator::class)
        ->name('settings.storage.update');

    Route::prefix('administration')->name('admin.')->middleware(EnsureUserIsAdministrator::class)->group(function () {
        Route::resource('users', UserController::class)->except(['index', 'show']);
        Route::resource('clients', ClientController::class)->except(['index', 'show']);
        Route::resource('project-types', ProjectTypeController::class)->except(['index', 'show']);
        Route::resource('environments', EnvironmentController::class)->except(['index', 'show']);
        Route::resource('services', ServiceController::class)->except(['index', 'show']);
    });

    /*
     * Administrator-only. Backups contain every client's architecture and the
     * recycle bin can destroy data permanently, so both sit behind an explicit
     * role check rather than the general `auth` guard.
     */
    Route::middleware(EnsureUserIsAdministrator::class)->prefix('administration')->name('admin.')->group(function () {
        Route::get('recycle-bin', [RecycleBinController::class, 'index'])->name('recycle-bin.index');
        Route::post('recycle-bin/diagrams/{id}/restore', [RecycleBinController::class, 'restoreDiagram'])->name('recycle-bin.diagrams.restore');
        Route::delete('recycle-bin/diagrams/{id}', [RecycleBinController::class, 'purgeDiagram'])->name('recycle-bin.diagrams.purge');
        Route::post('recycle-bin/projects/{id}/restore', [RecycleBinController::class, 'restoreProject'])->name('recycle-bin.projects.restore');
        Route::delete('recycle-bin/projects/{id}', [RecycleBinController::class, 'purgeProject'])->name('recycle-bin.projects.purge');

        Route::get('backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('backups', [BackupController::class, 'store'])->name('backups.store');
        Route::get('backups/{backup}/download', [BackupController::class, 'download'])->name('backups.download');
        Route::get('backups/{backup}/validate', [BackupController::class, 'validateArchive'])->name('backups.validate');
        Route::delete('backups/{backup}', [BackupController::class, 'destroy'])->name('backups.destroy');
    });
});
