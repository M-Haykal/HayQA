<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Jobs\EnqueueTestRunForWorker;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function index(): View
    {
        return view('projects.index', ['projects' => Project::query()->withCount('testRuns')->latest()->get()]);
    }

    public function create(): View
    {
        return view('projects.form', ['project' => new Project, 'editing' => false]);
    }

    public function store(StoreProjectRequest $request): RedirectResponse
    {
        $project = Project::query()->create($this->projectData($request->validated()));

        return to_route('projects.index')->with('status', "Project {$project->name} berhasil ditambahkan.");
    }

    public function show(Project $project): View
    {
        return view('projects.show', [
            'project' => $project,
            'runs' => $project->testRuns()->withCount(['pageResults', 'issues'])->latest()->limit(20)->get(),
        ]);
    }

    public function edit(Project $project): View
    {
        return view('projects.form', ['project' => $project, 'editing' => true]);
    }

    public function update(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        $project->update($this->projectData($request->validated(), $project));

        return to_route('projects.index')->with('status', "Project {$project->name} berhasil diperbarui.");
    }

    public function destroy(Project $project): RedirectResponse
    {
        $name = $project->name;
        foreach ($project->testRuns()->pluck('id') as $testRunId) {
            File::deleteDirectory(storage_path("app/public/qa-runs/{$testRunId}"));
        }
        File::deleteDirectory(storage_path("app/private/qa-sessions/project-{$project->id}"));
        $project->delete();

        return to_route('projects.index')->with('status', "Project {$name} berhasil dihapus.");
    }

    public function run(Project $project): RedirectResponse
    {
        $run = $project->testRuns()->create(['status' => 'queued']);
        EnqueueTestRunForWorker::dispatch($run->id);

        return to_route('projects.show', $project)->with('status', "Run #{$run->id} masuk antrean.");
    }

    /** @param array<string, mixed> $validated */
    private function projectData(array $validated, ?Project $project = null): array
    {
        $loginConfig = null;
        if (filled($validated['login_url'] ?? null)) {
            $method = $validated['login_method'] ?? 'form';
            $loginConfig = [
                'method' => $method,
                'url' => $validated['login_url'],
                'role' => $validated['login_role'] ?? 'default',
            ];

            if ($method === 'google') {
                foreach ([
                    'google_button_selector',
                ] as $field) {
                    $loginConfig[$field] = $validated[$field];
                }
                $loginConfig['google_identifier_selector'] = $validated['google_identifier_selector']
                    ?? 'input[type="email"], input[type="text"], #identifierId';
                $loginConfig['google_identifier_next_selector'] = $validated['google_identifier_next_selector']
                    ?? '#identifierNext';
                $loginConfig['google_password_selector'] = $validated['google_password_selector']
                    ?? 'input[type="password"]';
                $loginConfig['google_password_next_selector'] = $validated['google_password_next_selector']
                    ?? '#passwordNext';
                $loginConfig['google_identifier'] = $validated['google_identifier'];
                $loginConfig['google_password'] = $validated['google_password']
                    ?? ((($project?->login_config['method'] ?? 'form') === 'google')
                        ? ($project?->login_config['google_password'] ?? '')
                        : '');
            } else {
                $loginConfig += [
                    'username_selector' => $validated['username_selector'],
                    'password_selector' => $validated['password_selector'],
                    'submit_selector' => $validated['submit_selector'],
                    'username' => $validated['login_username'],
                    'password' => $validated['login_password']
                        ?? (($project?->login_config['method'] ?? 'form') === 'form'
                            ? ($project?->login_config['password'] ?? '')
                            : ''),
                ];
            }
        }

        return [
            'name' => $validated['name'],
            'base_url' => $validated['base_url'],
            'max_pages' => $validated['max_pages'],
            'max_depth' => $validated['max_depth'],
            'request_delay_ms' => $validated['request_delay_ms'],
            'respect_robots_txt' => (bool) ($validated['respect_robots_txt'] ?? false),
            'ai_issue_enrichment' => (bool) ($validated['ai_issue_enrichment'] ?? false),
            'login_config' => $loginConfig,
        ];
    }
}
