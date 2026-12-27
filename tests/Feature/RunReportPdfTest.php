<?php

namespace Tests\Feature;

use App\Jobs\GenerateRunReportPdf;
use App\Models\Project;
use App\Services\ReportPdfGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class RunReportPdfTest extends TestCase
{
    use RefreshDatabase;

    public function test_finished_run_downloads_a_pdf_with_a_project_based_filename(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put(
            'qa-runs/pdf-test/page.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a8B8AAAAASUVORK5CYII='),
        );
        $project = Project::factory()->create(['name' => 'QA Sample Store']);
        $testRun = $project->testRuns()->create([
            'status' => 'done',
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
            'summary' => ['page_count' => 1, 'total_issues' => 1],
        ]);
        $page = $testRun->pageResults()->create([
            'url' => 'https://example.test/catalog',
            'final_url' => 'https://example.test/catalog',
            'status_code' => 200,
            'screenshot_path' => 'qa-runs/pdf-test/page.png',
            'depth' => 0,
        ]);
        $page->issues()->create([
            'test_run_id' => $testRun->id,
            'type' => 'broken_link',
            'message' => 'HTTP 404',
            'title' => 'Link rusak: Katalog',
            'explanation' => 'Tujuan link mengembalikan status 404.',
            'suggested_fix' => 'Periksa route katalog.',
            'expected' => 'HTTP 2xx atau 3xx.',
            'actual' => 'HTTP 404.',
            'severity' => 'medium',
            'detail' => ['target' => 'https://example.test/missing'],
        ]);

        $response = $this->get(route('runs.pdf', $testRun));

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename="laporan-qa-sample-store-'.$testRun->finished_at->format('Y-m-d').'.pdf"');
        $pdf = $response->getContent();
        $this->assertIsString($pdf);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $pageCount = preg_match_all('/\/Type\s*\/Page\b/', $pdf);
        $this->assertGreaterThanOrEqual(1, $pageCount);
        $this->assertLessThan(10, $pageCount);
    }

    public function test_large_run_pdf_is_queued_and_ready_file_is_downloadable(): void
    {
        Queue::fake();
        Storage::fake('local');
        $project = Project::factory()->create(['name' => 'Large QA Store']);
        $testRun = $project->testRuns()->create(['status' => 'done', 'finished_at' => now()]);
        for ($index = 0; $index < 51; $index++) {
            $testRun->pageResults()->create([
                'url' => "https://example.test/page/{$index}",
                'status_code' => 200,
                'depth' => 1,
            ]);
        }

        $this->get(route('runs.show', [$project, $testRun]))->assertOk();
        Queue::assertPushed(GenerateRunReportPdf::class);
        $this->assertSame('queued', $testRun->fresh()->report_pdf_status);

        $path = "reports/run-{$testRun->id}.pdf";
        Storage::disk('local')->put($path, '%PDF-1.4 test');
        $testRun->update(['report_pdf_status' => 'ready', 'report_pdf_path' => $path]);
        $response = $this->get(route('runs.pdf', $testRun));
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_generator_keeps_a_large_issue_report_to_a_reasonable_page_count(): void
    {
        $project = Project::factory()->create(['name' => 'Large issue report']);
        $testRun = $project->testRuns()->create(['status' => 'done', 'finished_at' => now()]);
        $page = $testRun->pageResults()->create([
            'url' => 'https://example.test/catalog',
            'status_code' => 200,
            'depth' => 0,
        ]);
        for ($index = 0; $index < 201; $index++) {
            $page->issues()->create([
                'test_run_id' => $testRun->id,
                'type' => 'failed_request',
                'message' => "Request gagal {$index}.",
                'title' => "Resource gagal {$index}",
                'explanation' => 'Resource gagal dimuat dan memengaruhi konten halaman.',
                'suggested_fix' => 'Periksa endpoint, status server, dan konfigurasi jaringan.',
                'expected' => 'Request berhasil dimuat.',
                'actual' => 'Request gagal dimuat.',
                'severity' => 'medium',
                'detail' => ['status' => 503, 'url' => "https://example.test/resource/{$index}"],
            ]);
        }

        $generator = new ReportPdfGenerator;
        $this->assertTrue($generator->isLarge($testRun));
        $pdf = $generator->generate($testRun);
        $pageCount = preg_match_all('/\/Type\s*\/Page\b/', $pdf);
        $this->assertGreaterThan(1, $pageCount);
        $this->assertLessThan(100, $pageCount);
    }

    public function test_pdf_text_does_not_contain_project_login_credentials_or_sensitive_url_query_values(): void
    {
        $username = 'private-qa-username@example.test';
        $password = 'private-pdf-test-password';
        $project = Project::factory()->create([
            'name' => 'Credential privacy test',
            'login_config' => ['username' => $username, 'password' => $password],
        ]);
        $testRun = $project->testRuns()->create(['status' => 'done', 'finished_at' => now()]);
        $page = $testRun->pageResults()->create([
            'url' => 'https://example.test/catalog?access_token=private-url-token',
            'status_code' => 200,
            'depth' => 0,
        ]);
        $page->issues()->create([
            'test_run_id' => $testRun->id,
            'type' => 'failed_request',
            'message' => "Request gagal untuk {$username}; password={$password}",
            'title' => 'Request gagal',
            'explanation' => 'Request gagal dimuat.',
            'suggested_fix' => 'Periksa endpoint.',
            'expected' => 'Request berhasil.',
            'actual' => "Gagal dengan {$username} dan {$password}",
            'severity' => 'medium',
            'detail' => ['url' => 'https://example.test/api?token=private-url-token', 'password' => $password],
        ]);

        $pdf = (new ReportPdfGenerator)->generate($testRun);
        $pdftotext = (new ExecutableFinder)->find('pdftotext');
        if ($pdftotext === null) {
            $this->markTestSkipped('pdftotext tidak tersedia untuk pemeriksaan teks PDF.');
        }
        $pdfPath = tempnam(sys_get_temp_dir(), 'qa-report-');
        file_put_contents($pdfPath, $pdf);
        try {
            $process = new Process([$pdftotext, $pdfPath, '-']);
            $process->mustRun();
            $text = $process->getOutput();
        } finally {
            @unlink($pdfPath);
        }

        $this->assertStringNotContainsString($username, $text);
        $this->assertStringNotContainsString($password, $text);
        $this->assertStringNotContainsString('private-url-token', $text);
        $this->assertStringContainsString('[disamarkan]', $text);
    }

    public function test_pdf_route_keeps_nested_report_route_scope(): void
    {
        $project = Project::factory()->create();
        $otherProject = Project::factory()->create();
        $testRun = $otherProject->testRuns()->create(['status' => 'done']);

        $this->get(route('runs.scoped-pdf', [$project, $testRun]))->assertNotFound();
    }
}
