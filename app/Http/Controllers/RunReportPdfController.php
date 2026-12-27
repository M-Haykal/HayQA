<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateRunReportPdf;
use App\Models\Project;
use App\Models\TestRun;
use App\Services\ReportPdfGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RunReportPdfController extends Controller
{
    public function scoped(Project $project, TestRun $testRun, ReportPdfGenerator $generator): Response|JsonResponse
    {
        return $this($testRun, $generator);
    }

    public function __invoke(TestRun $testRun, ReportPdfGenerator $generator): Response|JsonResponse
    {
        if (! in_array($testRun->status, ['done', 'failed'], true)) {
            return response()->json(['message' => 'PDF tersedia setelah run selesai.'], 409);
        }

        if ($generator->isLarge($testRun)) {
            if ($testRun->report_pdf_status === 'ready'
                && $testRun->report_pdf_path
                && Storage::disk('local')->exists($testRun->report_pdf_path)) {
                return $this->downloadStored($testRun);
            }

            if (in_array($testRun->report_pdf_status, ['none', 'failed', 'ready'], true)) {
                $claimed = TestRun::query()
                    ->whereKey($testRun->id)
                    ->whereIn('report_pdf_status', ['none', 'failed', 'ready'])
                    ->update(['report_pdf_status' => 'queued', 'report_pdf_path' => null]);
                if ($claimed > 0) {
                    GenerateRunReportPdf::dispatch($testRun->id);
                }
            }

            return response()->json([
                'status' => $testRun->fresh()->report_pdf_status,
                'message' => 'Laporan PDF sedang disiapkan. Muat ulang halaman laporan setelah beberapa saat.',
            ], 202);
        }

        $filename = $this->filename($testRun);

        return response($generator->generate($testRun), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function status(TestRun $testRun, ReportPdfGenerator $generator): JsonResponse
    {
        $ready = ! $generator->isLarge($testRun)
            || ($testRun->report_pdf_status === 'ready'
                && $testRun->report_pdf_path
                && Storage::disk('local')->exists($testRun->report_pdf_path));

        return response()->json([
            'status' => $testRun->report_pdf_status,
            'ready' => (bool) $ready,
        ]);
    }

    private function downloadStored(TestRun $testRun): Response
    {
        return response()->download(
            Storage::disk('local')->path($testRun->report_pdf_path),
            $this->filename($testRun),
            ['Cache-Control' => 'private, no-store'],
        );
    }

    private function filename(TestRun $testRun): string
    {
        $testRun->loadMissing('project');
        $slug = Str::slug($testRun->project->name) ?: 'project';
        $date = ($testRun->finished_at ?? $testRun->created_at ?? now())->format('Y-m-d');

        return "laporan-{$slug}-{$date}.pdf";
    }
}
