<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WorkerIssueEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejects_issue_without_worker_token_with_401(): void
    {
        config(['services.qa_worker.token' => 'test-worker-token']);
        $testRun = Project::factory()->create()->testRuns()->create(['status' => 'running']);

        $this->postJson(route('worker.runs.issues.store', $testRun), [
            'type' => 'http_error',
            'message' => 'HTTP 500',
        ])->assertUnauthorized();
        $this->assertDatabaseCount('issues', 0);
    }

    public function test_worker_issue_endpoint_enriches_and_persists_valid_raw_issue(): void
    {
        config(['services.qa_worker.token' => 'test-worker-token']);
        $testRun = Project::factory()->create()->testRuns()->create(['status' => 'running']);
        $page = $testRun->pageResults()->create([
            'url' => 'https://example.test/',
            'status_code' => 500,
            'depth' => 0,
        ]);

        $this->withToken('test-worker-token')
            ->postJson(route('worker.runs.issues.store', $testRun), [
                'page_result_id' => $page->id,
                'type' => 'http_error',
                'url' => 'https://example.test/',
                'status' => 500,
                'message' => 'Halaman mengembalikan HTTP 500.',
                'detail' => ['is_homepage' => true],
            ])
            ->assertCreated()
            ->assertJsonStructure(['id']);

        $this->assertDatabaseHas('issues', [
            'test_run_id' => $testRun->id,
            'page_result_id' => $page->id,
            'type' => 'http_error',
            'title' => 'Halaman mengembalikan HTTP error',
            'severity' => 'high',
        ]);
    }

    public function test_worker_cannot_attach_issue_to_page_from_another_run(): void
    {
        config(['services.qa_worker.token' => 'test-worker-token']);
        $project = Project::factory()->create();
        $testRun = $project->testRuns()->create(['status' => 'running']);
        $otherRun = $project->testRuns()->create(['status' => 'running']);
        $page = $otherRun->pageResults()->create([
            'url' => 'https://example.test/other',
            'status_code' => 200,
            'depth' => 0,
        ]);

        $this->withToken('test-worker-token')
            ->postJson(route('worker.runs.issues.store', $testRun), [
                'page_result_id' => $page->id,
                'type' => 'broken_link',
                'message' => 'HTTP 404',
            ])
            ->assertUnprocessable();
        $this->assertDatabaseCount('issues', 0);
    }

    public function test_enabled_project_uses_gemini_enrichment_and_marks_the_issue(): void
    {
        config([
            'services.qa_worker.token' => 'test-worker-token',
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-3.5-flash-lite',
        ]);
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'explanation' => 'Endpoint katalog yang ditautkan mengembalikan HTTP 404.',
                    'suggested_fix' => 'Pastikan route dan slug katalog masih aktif.',
                ])]]]]],
            ]),
        ]);
        $project = Project::factory()->create(['ai_issue_enrichment' => true]);
        $testRun = $project->testRuns()->create(['status' => 'running']);

        $this->withToken('test-worker-token')
            ->postJson(route('worker.runs.issues.store', $testRun), [
                'type' => 'broken_link',
                'url' => 'https://example.test/catalog',
                'status' => 404,
                'message' => 'Link katalog mengembalikan HTTP 404.',
                'detail' => ['external' => false, 'link_text' => 'Katalog', 'status' => 404],
            ])
            ->assertCreated();

        $this->assertDatabaseHas('issues', [
            'test_run_id' => $testRun->id,
            'ai_enriched' => true,
            'explanation' => 'Endpoint katalog yang ditautkan mengembalikan HTTP 404.',
            'suggested_fix' => 'Pastikan route dan slug katalog masih aktif.',
        ]);
        Http::assertSentCount(1);
    }
}
