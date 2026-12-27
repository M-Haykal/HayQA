<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestRunReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_run_report_shows_saved_page_results_and_issue_counts(): void
    {
        $project = Project::factory()->create();
        $startedAt = now()->subMinutes(2)->setMicrosecond(0);
        $testRun = $project->testRuns()->create([
            'status' => 'done',
            'started_at' => $startedAt,
            'finished_at' => (clone $startedAt)->addSeconds(120),
            'summary' => [
                'page_count' => 1,
                'issue_counts' => ['broken_link' => 1],
                'total_issues' => 1,
            ],
        ]);
        $page = $testRun->pageResults()->create([
            'url' => 'https://example.test/',
            'final_url' => 'https://example.test/home',
            'status_code' => 200,
            'redirect_chain' => [
                ['url' => 'https://example.test/', 'status' => 301],
                ['url' => 'https://example.test/home', 'status' => 200],
            ],
            'screenshot_path' => 'qa-runs/1/page.png',
            'depth' => 0,
        ]);
        $page->issues()->create([
            'test_run_id' => $testRun->id,
            'type' => 'broken_link',
            'message' => 'Link mengembalikan HTTP 404.',
            'title' => 'Link rusak: Lihat Semua',
            'explanation' => 'Link tujuan mengembalikan error.',
            'suggested_fix' => 'Periksa route dan slug.',
            'expected' => 'Status HTTP 2xx atau 3xx.',
            'actual' => 'Status HTTP 404.',
            'severity' => 'medium',
            'ai_enriched' => true,
            'detail' => ['target' => 'https://example.test/missing', 'status' => 404],
        ]);

        $this->getJson(route('runs.status', [$project, $testRun]))
            ->assertOk()
            ->assertJsonPath('status', 'done')
            ->assertJsonPath('summary.page_count', 1)
            ->assertJsonPath('summary.issue_counts.broken_link', 1)
            ->assertJsonPath('summary.total_issues', 1)
            ->assertJsonPath('crawl_limits.max_pages', 50)
            ->assertJsonPath('duration_seconds', 120)
            ->assertJsonPath('pages.0.status_code', 200)
            ->assertJsonPath('pages.0.issues.0.detail.status', 404)
            ->assertJsonPath('pages.0.issues.0.title', 'Link rusak: Lihat Semua')
            ->assertJsonPath('pages.0.issues.0.severity', 'medium')
            ->assertJsonPath('pages.0.issues.0.ai_enriched', true)
            ->assertJsonPath('pages.0.issues.0.expected', 'Status HTTP 2xx atau 3xx.');
    }

    public function test_run_report_returns_not_found_for_another_projects_run(): void
    {
        $project = Project::factory()->create();
        $otherProject = Project::factory()->create();
        $testRun = $otherProject->testRuns()->create(['status' => 'queued']);

        $this->get(route('runs.show', [$project, $testRun]))->assertNotFound();
        $this->getJson(route('runs.status', [$project, $testRun]))->assertNotFound();
    }
}
