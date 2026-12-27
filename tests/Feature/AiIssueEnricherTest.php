<?php

namespace Tests\Feature;

use App\Models\Issue;
use App\Services\AiIssueEnricher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiIssueEnricherTest extends TestCase
{
    public function test_enriches_issue_with_compact_context_and_caches_the_result(): void
    {
        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-3.5-flash-lite',
        ]);
        Cache::flush();
        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode([
                        'explanation' => 'Request katalog mengembalikan status 404.',
                        'suggested_fix' => 'Periksa route katalog dan slug tautannya.',
                    ])]]],
                ]],
            ]),
        ]);
        Http::preventStrayRequests();

        $issue = new Issue([
            'type' => 'broken_link',
            'message' => 'Link katalog mengembalikan HTTP 404.',
            'detail' => [
                'status' => 404,
                'link_text' => 'Katalog',
                'target' => 'https://example.test/catalog?token=private-token-value',
            ],
        ]);
        $enricher = new AiIssueEnricher;

        $enrichment = $enricher->enrich($issue, 101);
        $cachedEnrichment = $enricher->enrich($issue, 101);

        $this->assertSame('Request katalog mengembalikan status 404.', $enrichment['explanation']);
        $this->assertSame('Periksa route katalog dan slug tautannya.', $cachedEnrichment['suggested_fix']);
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $prompt = (string) ($request->data()['contents'][0]['parts'][0]['text'] ?? '');

            return str_contains($prompt, 'example.test/catalog')
                && ! str_contains($prompt, 'private-token-value')
                && str_contains($prompt, 'Katalog');
        });
    }

    public function test_returns_null_when_gemini_returns_invalid_json(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key']);
        Cache::flush();
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'not json']]]]],
            ]),
        ]);
        Http::preventStrayRequests();

        $enrichment = (new AiIssueEnricher)->enrich(new Issue([
            'type' => 'console_error',
            'message' => 'Uncaught TypeError.',
            'detail' => ['level' => 'error'],
        ]), 102);

        $this->assertNull($enrichment);
        Http::assertSentCount(1);
    }

    public function test_never_makes_more_than_twenty_uncached_calls_per_run(): void
    {
        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.issue_enrichment_max_calls_per_run' => 20,
        ]);
        Cache::flush();
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'explanation' => 'Issue terdeteksi pada resource.',
                    'suggested_fix' => 'Periksa resource terkait.',
                ])]]]]],
            ]),
        ]);
        Http::preventStrayRequests();

        $enricher = new AiIssueEnricher;
        $lastEnrichment = null;
        for ($issueNumber = 1; $issueNumber <= 21; $issueNumber++) {
            $lastEnrichment = $enricher->enrich(new Issue([
                'type' => 'failed_request',
                'message' => "Resource gagal {$issueNumber}.",
                'detail' => ['url' => "https://example.test/resource/{$issueNumber}"],
            ]), 103);
        }

        $this->assertNull($lastEnrichment);
        Http::assertSentCount(20);
    }
}
