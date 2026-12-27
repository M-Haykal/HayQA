<?php

namespace App\Jobs;

use App\Models\TestRun;
use App\Models\WorkerJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class EnqueueTestRunForWorker implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(public int $testRunId)
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        if (! TestRun::query()->whereKey($this->testRunId)->exists()) {
            return;
        }

        WorkerJob::query()->firstOrCreate(
            ['test_run_id' => $this->testRunId],
            ['payload' => ['test_run_id' => $this->testRunId]],
        );
    }
}
