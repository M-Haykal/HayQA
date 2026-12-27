<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectAiEnrichmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_creation_can_disable_gemini_issue_enrichment(): void
    {
        $this->post(route('projects.store'), [
            'name' => 'Tanpa AI',
            'base_url' => 'https://example.test',
            'max_pages' => 10,
            'max_depth' => 2,
            'request_delay_ms' => 500,
            'respect_robots_txt' => '1',
        ])->assertRedirect(route('projects.index'));

        $project = Project::query()->where('name', 'Tanpa AI')->firstOrFail();
        $this->assertFalse($project->ai_issue_enrichment);
    }

    public function test_project_update_can_enable_gemini_issue_enrichment(): void
    {
        $project = Project::factory()->create(['ai_issue_enrichment' => false]);

        $this->put(route('projects.update', $project), [
            'name' => $project->name,
            'base_url' => $project->base_url,
            'max_pages' => $project->max_pages,
            'max_depth' => $project->max_depth,
            'request_delay_ms' => $project->request_delay_ms,
            'ai_issue_enrichment' => '1',
        ])->assertRedirect(route('projects.index'));

        $this->assertTrue($project->fresh()->ai_issue_enrichment);
    }
}
