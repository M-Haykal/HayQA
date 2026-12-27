<?php

use App\Http\Controllers\ProjectController;
use App\Http\Controllers\RunReportPdfController;
use App\Http\Controllers\TestRunController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/projects');
Route::resource('projects', ProjectController::class);
Route::post('/projects/{project}/runs', [ProjectController::class, 'run'])->name('projects.run');
Route::scopeBindings()->group(function (): void {
    Route::get('/projects/{project}/runs/{testRun}', [TestRunController::class, 'show'])->name('runs.show');
    Route::get('/projects/{project}/runs/{testRun}/status', [TestRunController::class, 'status'])->name('runs.status');
    Route::get('/projects/{project}/runs/{testRun}/report.pdf', [RunReportPdfController::class, 'scoped'])->name('runs.scoped-pdf');
});
Route::get('/test-runs/{testRun}/report.pdf', RunReportPdfController::class)->name('runs.pdf');
Route::get('/test-runs/{testRun}/report.pdf/status', [RunReportPdfController::class, 'status'])->name('runs.pdf.status');
