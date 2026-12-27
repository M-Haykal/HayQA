<?php

namespace App\Services;

use App\Models\Issue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AiIssueEnricher
{
    private const CACHE_TTL_DAYS = 30;

    /** @return array{explanation: string, suggested_fix: string}|null */
    public function enrich(Issue $issue, int $runId): ?array
    {
        $input = $this->compactInput($issue);
        $cacheKey = 'qa-assistant:gemini:issue:'.hash('sha256', json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        try {
            $cached = Cache::get($cacheKey);
            if ($this->validEnrichment($cached)) {
                return $cached;
            }

            $apiKey = trim((string) config('services.gemini.api_key', ''));
            if ($apiKey === '') {
                Log::warning('Gemini issue enrichment is disabled because the API key is not loaded.');

                return null;
            }
            if (! $this->reserveRunCall($runId)) {
                return null;
            }

            $model = (string) config('services.gemini.model', 'gemini-3.5-flash-lite');
            $response = Http::acceptJson()
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->connectTimeout(5)
                ->timeout(15)
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'contents' => [[
                        'parts' => [[
                            'text' => $this->prompt($input),
                        ]],
                    ]],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'responseSchema' => [
                            'type' => 'OBJECT',
                            'properties' => [
                                'explanation' => ['type' => 'STRING'],
                                'suggested_fix' => ['type' => 'STRING'],
                            ],
                            'required' => ['explanation', 'suggested_fix'],
                        ],
                        'temperature' => 0.2,
                        'maxOutputTokens' => 180,
                    ],
                ]);

            if (! $response->successful()) {
                Log::warning('Gemini issue enrichment request failed.', [
                    'status' => $response->status(),
                    'model' => $model,
                ]);

                return null;
            }

            $text = $response->json('candidates.0.content.parts.0.text');
            if (! is_string($text) || trim($text) === '') {
                return null;
            }

            $decoded = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
            if (! $this->validEnrichment($decoded)) {
                return null;
            }

            $enrichment = [
                'explanation' => mb_substr(trim($decoded['explanation']), 0, 700),
                'suggested_fix' => mb_substr(trim($decoded['suggested_fix']), 0, 900),
            ];
            Cache::put($cacheKey, $enrichment, now()->addDays(self::CACHE_TTL_DAYS));

            return $enrichment;
        } catch (Throwable $error) {
            Log::warning('Gemini issue enrichment could not complete.', [
                'error_type' => class_basename($error),
            ]);

            return null;
        }
    }

    /** @return array<string, int|string|null> */
    private function compactInput(Issue $issue): array
    {
        $detail = is_array($issue->detail) ? $issue->detail : [];
        $status = $detail['status'] ?? null;
        $resourceUrl = $detail['target'] ?? $detail['url'] ?? null;

        return [
            'type' => mb_substr((string) $issue->type, 0, 40),
            'message' => $this->safeText((string) $issue->message, 500),
            'status' => is_numeric($status) ? (int) $status : null,
            'link_text' => isset($detail['link_text']) ? $this->safeText((string) $detail['link_text'], 100) : null,
            'resource' => is_string($resourceUrl) ? $this->safeResourcePath($resourceUrl) : null,
            'failure_reason' => isset($detail['reason']) ? $this->safeText((string) $detail['reason'], 160) : null,
            'console_level' => isset($detail['level']) ? mb_substr((string) $detail['level'], 0, 20) : null,
        ];
    }

    /** @param array<string, int|string|null> $input */
    private function prompt(array $input): string
    {
        return 'Beri penjelasan dan saran perbaikan QA yang spesifik berdasarkan data issue berikut. '
            .'Jangan mengarang penyebab yang tidak didukung data. Tulis dalam Bahasa Indonesia. '
            .'Masing-masing maksimal dua kalimat dan langsung dapat ditindaklanjuti. Data: '
            .json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function safeResourcePath(string $url): ?string
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            return null;
        }

        $host = $parts['host'] ?? null;
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = mb_substr((string) ($parts['path'] ?? '/'), 0, 180);

        return $host ? mb_substr($host.$port.$path, 0, 255) : $path;
    }

    private function safeText(string $text, int $limit): string
    {
        $text = preg_replace('/\b(password|passwd|token|secret|authorization|cookie)\s*[:=]\s*[^\s&,;]+/i', '$1=[redacted]', $text) ?? '';
        $text = preg_replace('/\bBearer\s+[^\s,;]+/i', 'Bearer [redacted]', $text) ?? '';
        $text = preg_replace('/https?:\/\/[^\s"\'<>]+/i', '[URL]', $text) ?? '';

        return mb_substr(trim($text), 0, $limit);
    }

    private function reserveRunCall(int $runId): bool
    {
        $key = "qa-assistant:gemini:run:{$runId}:calls";
        Cache::add($key, 0, now()->addHours(24));
        $callCount = Cache::increment($key);
        $maximumCalls = max(1, (int) config('services.gemini.issue_enrichment_max_calls_per_run', 20));

        if ($callCount <= $maximumCalls) {
            return true;
        }

        Cache::decrement($key);

        return false;
    }

    private function validEnrichment(mixed $value): bool
    {
        return is_array($value)
            && isset($value['explanation'], $value['suggested_fix'])
            && is_string($value['explanation'])
            && is_string($value['suggested_fix'])
            && trim($value['explanation']) !== ''
            && trim($value['suggested_fix']) !== '';
    }
}
