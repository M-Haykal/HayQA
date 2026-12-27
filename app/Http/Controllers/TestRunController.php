<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateRunReportPdf;
use App\Models\Project;
use App\Models\TestRun;
use App\Services\ReportPdfGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class TestRunController extends Controller
{
    public function show(Project $project, TestRun $testRun, ReportPdfGenerator $pdfGenerator): View
    {
        $pdfIsLarge = $pdfGenerator->isLarge($testRun);
        if ($pdfIsLarge && in_array($testRun->status, ['done', 'failed'], true)) {
            $fileReady = $testRun->report_pdf_status === 'ready'
                && $testRun->report_pdf_path
                && Storage::disk('local')->exists($testRun->report_pdf_path);

            if (! $fileReady && in_array($testRun->report_pdf_status, ['none', 'failed', 'ready'], true)) {
                $claimed = TestRun::query()
                    ->whereKey($testRun->id)
                    ->whereIn('report_pdf_status', ['none', 'failed', 'ready'])
                    ->update(['report_pdf_status' => 'queued', 'report_pdf_path' => null]);

                if ($claimed > 0) {
                    GenerateRunReportPdf::dispatch($testRun->id);
                }
            }
            $testRun->refresh();
        }

        $pdfReady = ! $pdfIsLarge || ($testRun->report_pdf_status === 'ready'
            && $testRun->report_pdf_path
            && Storage::disk('local')->exists($testRun->report_pdf_path));

        return view('runs.show', compact('project', 'testRun', 'pdfIsLarge', 'pdfReady'));
    }

    public function status(Project $project, TestRun $testRun): JsonResponse
    {
        $testRun->load(['pageResults.issues']);
        $summary = $testRun->summary;
        $startedAt = $testRun->started_at;

        if ($summary === null) {
            $issueCounts = $testRun->issues()
                ->selectRaw('type, COUNT(*) AS issue_count')
                ->groupBy('type')
                ->pluck('issue_count', 'type')
                ->map(fn ($count): int => (int) $count)
                ->all();
            $summary = [
                'page_count' => $testRun->pageResults->count(),
                'issue_counts' => $issueCounts,
                'total_issues' => array_sum($issueCounts),
            ];
        }

        return response()->json([
            'id' => $testRun->id,
            'status' => $testRun->status,
            'started_at' => $testRun->started_at?->toIso8601String(),
            'finished_at' => $testRun->finished_at?->toIso8601String(),
            'duration_seconds' => $startedAt
                ? (int) max(0, $startedAt->diffInSeconds($testRun->finished_at ?? now()))
                : null,
            'crawl_limits' => [
                'max_pages' => $project->max_pages,
                'max_depth' => $project->max_depth,
                'request_delay_ms' => $project->request_delay_ms,
            ],
            'summary' => $summary,
            'report_pdf' => [
                'status' => $testRun->report_pdf_status,
                'ready' => $testRun->report_pdf_status === 'ready'
                    && $testRun->report_pdf_path
                    && Storage::disk('local')->exists($testRun->report_pdf_path),
            ],
            'pages' => $testRun->pageResults->map(fn ($page): array => [
                'id' => $page->id,
                'url' => $page->url,
                'final_url' => $page->final_url,
                'status_code' => $page->status_code,
                'redirect_chain' => $page->redirect_chain ?? [],
                'depth' => $page->depth,
                'screenshot_url' => $page->screenshot_path
                    ? Storage::disk('public')->url($page->screenshot_path)
                    : null,
                'issues' => $page->issues->map(fn ($issue): array => [
                    'id' => $issue->id,
                    'type' => $issue->type,
                    'message' => $issue->message,
                    'title' => $issue->title,
                    'severity' => $issue->severity,
                    'explanation' => $issue->explanation,
                    'suggested_fix' => $issue->suggested_fix,
                    'ai_enriched' => $issue->ai_enriched,
                    'expected' => $issue->expected,
                    'actual' => $issue->actual,
                    'detail' => $issue->detail ?? [],
                ])->all(),
            ])->all(),
        ]);
    }
}
