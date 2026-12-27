<?php

use App\Http\Controllers\WorkerIssueController;
use App\Http\Middleware\VerifyQaWorkerToken;
use Illuminate\Support\Facades\Route;

Route::post('/worker/runs/{testRun}/issues', [WorkerIssueController::class, 'store'])
    ->middleware(VerifyQaWorkerToken::class)
    ->name('worker.runs.issues.store');
