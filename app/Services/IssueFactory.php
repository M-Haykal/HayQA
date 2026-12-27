<?php

namespace App\Services;

use App\Models\Issue;
use App\Models\TestRun;
use App\Support\IssueTemplates;
use InvalidArgumentException;

class IssueFactory
{
    /** @param array{type: string, message: string, url?: ?string, status?: ?int, page_result_id?: ?int, detail?: array<string, mixed>} $raw */
    public function make(TestRun $testRun, array $raw): Issue
    {
        $type = $raw['type'];
        $detail = is_array($raw['detail'] ?? null) ? $raw['detail'] : [];
        $status = isset($raw['status']) ? (int) $raw['status'] : (isset($detail['status']) ? (int) $detail['status'] : null);
        $templates = IssueTemplates::for($type, $raw);

        return new Issue([
            'test_run_id' => $testRun->id,
            'page_result_id' => $raw['page_result_id'] ?? null,
            'type' => $type,
            'message' => mb_substr($raw['message'], 0, 4000),
            'detail' => array_filter([
                ...$detail,
                'url' => $raw['url'] ?? null,
                'status' => $status,
            ], fn (mixed $value): bool => $value !== null),
            ...$templates,
            'severity' => $this->severity($type, $status, $detail),
        ]);
    }

    /** @param array<string, mixed> $detail */
    private function severity(string $type, ?int $status, array $detail): string
    {
        return match ($type) {
            'http_error' => ($status !== null && $status >= 500) || ($detail['is_homepage'] ?? false) ? 'high' : 'medium',
            'console_error' => ($detail['level'] ?? 'error') === 'warning'
                ? 'low'
                : (($detail['main_feature_failed'] ?? false) ? 'high' : 'medium'),
            'broken_link' => ($detail['external'] ?? false) ? 'low' : 'medium',
            'failed_request' => ($detail['is_homepage'] ?? false)
                ? 'high'
                : ($status !== null && $status >= 400 && $status < 500 ? 'medium' : 'low'),
            'redirect_loop' => 'high',
            default => throw new InvalidArgumentException('Jenis issue tidak didukung.'),
        };
    }
}
