<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreWorkerIssueRequest;
use App\Models\TestRun;
use App\Services\AiIssueEnricher;
use App\Services\IssueFactory;
use Illuminate\Http\JsonResponse;

class WorkerIssueController extends Controller
{
    public function store(
        StoreWorkerIssueRequest $request,
        TestRun $testRun,
        IssueFactory $issueFactory,
        AiIssueEnricher $aiIssueEnricher,
    ): JsonResponse {
        $issue = $issueFactory->make($testRun, $request->validated());
        $testRun->loadMissing('project');

        if ($testRun->project->ai_issue_enrichment) {
            $enrichment = $aiIssueEnricher->enrich($issue, $testRun->id);
            if ($enrichment !== null) {
                $issue->fill($enrichment);
                $issue->ai_enriched = true;
            }
        }

        $testRun->issues()->save($issue);

        return response()->json(['id' => $issue->id], 201);
    }
}
