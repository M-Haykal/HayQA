<?php

namespace App\Jobs;

use App\Models\TestRun;
use App\Services\ReportPdfGenerator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateRunReportPdf implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 2;

    public int $timeout = 300;

    public function __construct(public int $testRunId) {}

    public function handle(ReportPdfGenerator $generator): void
    {
        $testRun = TestRun::query()->findOrFail($this->testRunId);
        if (! in_array($testRun->status, ['done', 'failed'], true)) {
            $testRun->update(['report_pdf_status' => 'none']);

            return;
        }

        $testRun->update(['report_pdf_status' => 'processing']);
        $path = "reports/run-{$testRun->id}.pdf";
        Storage::disk('local')->put($path, $generator->generate($testRun));
        $testRun->update([
            'report_pdf_path' => $path,
            'report_pdf_status' => 'ready',
        ]);
    }

    public function failed(Throwable $exception): void
    {
        TestRun::query()->whereKey($this->testRunId)->update(['report_pdf_status' => 'failed']);
        Log::warning('Run PDF generation failed.', [
            'test_run_id' => $this->testRunId,
            'error_type' => class_basename($exception),
        ]);
    }
}
