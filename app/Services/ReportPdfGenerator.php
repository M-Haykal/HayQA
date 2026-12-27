<?php

namespace App\Services;

use App\Models\Issue;
use App\Models\PageResult;
use App\Models\TestRun;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

class ReportPdfGenerator
{
    private const MAX_SCREENSHOT_WIDTH = 1200;

    private const MAX_SCREENSHOT_HEIGHT = 1500;

    public function isLarge(TestRun $testRun): bool
    {
        return $testRun->pageResults()->count() > 50 || $testRun->issues()->count() > 200;
    }

    public function generate(TestRun $testRun): string
    {
        $testRun->loadMissing(['project', 'pageResults.issues', 'issues.pageResult']);
        $secrets = array_values(array_filter([
            $testRun->project->login_config['username'] ?? null,
            $testRun->project->login_config['password'] ?? null,
            $testRun->project->login_config['google_identifier'] ?? null,
            $testRun->project->login_config['google_password'] ?? null,
        ], fn ($value): bool => is_string($value) && $value !== ''));

        $issues = $testRun->issues->map(fn (Issue $issue): array => $this->issueData($issue, $secrets));
        $severityOrder = ['high' => 0, 'medium' => 1, 'low' => 2];
        $issues = $issues->sortBy(fn (array $issue): int => $severityOrder[$issue['severity']] ?? 3)->values();
        $issueGroups = collect(['high', 'medium', 'low'])
            ->mapWithKeys(fn (string $severity): array => [$severity => $issues->where('severity', $severity)->values()]);

        $pages = $testRun->pageResults->map(function (PageResult $page) use ($secrets): array {
            return [
                'url' => $this->safeUrl((string) $page->url, $secrets),
                'screenshot' => $page->issues->isNotEmpty() ? $this->screenshotDataUri($page) : null,
                'issue_titles' => $page->issues->map(fn (Issue $issue): string => $this->safeText((string) ($issue->title ?: $issue->message), $secrets, 180))->values()->all(),
            ];
        })->filter(fn (array $page): bool => $page['screenshot'] !== null)->values();

        $issueCounts = $issues->countBy('type')->sortKeys();
        $severityCounts = $issues->countBy('severity');
        $durationSeconds = $testRun->started_at
            ? (int) max(0, $testRun->started_at->diffInSeconds($testRun->finished_at ?? now()))
            : null;

        $printedAt = now();
        $pdf = Pdf::loadView('reports.pdf', [
            'projectName' => $this->safeText((string) $testRun->project->name, $secrets, 255),
            'baseUrl' => $this->safeUrl((string) $testRun->project->base_url, $secrets),
            'testRun' => $testRun,
            'pages' => $testRun->pageResults,
            'issueGroups' => $issueGroups,
            'issues' => $issues,
            'issueCounts' => $issueCounts,
            'severityCounts' => $severityCounts,
            'screenshots' => $pages,
            'durationSeconds' => $durationSeconds,
            'printedAt' => $printedAt,
        ])
            ->setPaper('a4', 'portrait')
            ->setOption('isRemoteEnabled', false);

        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $dompdf->getCanvas()->page_text(
            38,
            812,
            'QA Assistant  |  Dicetak '.$printedAt->format('d-m-Y H:i').'  |  Halaman {PAGE_NUM} dari {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal'),
            8,
            [0.38, 0.43, 0.48],
        );

        return $pdf->output();
    }

    /** @return array<string, mixed> */
    private function issueData(Issue $issue, array $secrets): array
    {
        $pageUrl = $issue->pageResult?->url;

        return [
            'type' => $this->safeText((string) $issue->type, $secrets, 80),
            'severity' => in_array($issue->severity, ['high', 'medium', 'low'], true) ? $issue->severity : 'low',
            'title' => $this->safeText((string) ($issue->title ?: str($issue->type)->replace('_', ' ')->title()), $secrets, 300),
            'page_url' => $pageUrl ? $this->safeUrl($pageUrl, $secrets) : 'Tidak terkait halaman',
            'explanation' => $this->safeText((string) ($issue->explanation ?: $issue->message), $secrets, 1200),
            'suggested_fix' => $this->safeText((string) ($issue->suggested_fix ?: 'Tinjau detail teknis dan perbaiki resource yang terdampak.'), $secrets, 1500),
            'expected' => $this->safeText((string) ($issue->expected ?: '—'), $secrets, 800),
            'actual' => $this->safeText((string) ($issue->actual ?: $issue->message), $secrets, 800),
            'detail' => $this->safeDetail(is_array($issue->detail) ? $issue->detail : [], $secrets),
        ];
    }

    /** @param array<string, mixed> $detail
     * @return array<string, mixed>
     */
    private function safeDetail(array $detail, array $secrets): array
    {
        $safe = [];
        foreach ($detail as $key => $value) {
            $name = (string) $key;
            if (preg_match('/password|passwd|username|email|phone|cookie|token|secret|authorization|credential/i', $name)) {
                $safe[$name] = '[disamarkan]';
            } elseif (is_array($value)) {
                $safe[$name] = $this->safeDetail($value, $secrets);
            } elseif (is_string($value)) {
                $safe[$name] = $this->safeText($value, $secrets, 1000);
            } elseif (is_scalar($value) || $value === null) {
                $safe[$name] = $value;
            }
        }

        return $safe;
    }

    private function safeText(string $text, array $secrets, int $limit): string
    {
        $text = preg_replace_callback('/https?:\/\/[^\s"\'<>]+/i', fn (array $match): string => $this->safeUrl($match[0], $secrets), $text) ?? '';

        return $this->redactSecrets($text, $secrets, $limit);
    }

    private function redactSecrets(string $text, array $secrets, int $limit): string
    {
        foreach ($secrets as $secret) {
            $text = str_ireplace([$secret, rawurlencode($secret)], '[disamarkan]', $text);
        }

        return mb_substr(trim($text), 0, $limit);
    }

    private function safeUrl(string $value, array $secrets): string
    {
        $parts = parse_url($value);
        if (! is_array($parts) || ! isset($parts['host'])) {
            return $this->safeText($value, $secrets, 2048);
        }

        $url = ($parts['scheme'] ?? 'https').'://'.$parts['host'];
        if (isset($parts['port'])) {
            $url .= ':'.$parts['port'];
        }
        $url .= $parts['path'] ?? '/';

        $query = [];
        parse_str($parts['query'] ?? '', $query);
        foreach ($query as $key => $queryValue) {
            if (preg_match('/token|secret|password|passwd|auth|session|cookie|code|state|nonce|key/i', (string) $key)) {
                $query[$key] = '[disamarkan]';
            }
        }
        if ($query !== []) {
            $url .= '?'.http_build_query($query);
        }

        return $this->redactSecrets($url, $secrets, 2048);
    }

    private function screenshotDataUri(PageResult $page): ?string
    {
        $path = $page->screenshot_path;
        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        $bytes = Storage::disk('public')->get($path);
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::MAX_SCREENSHOT_WIDTH / max(1, $width), self::MAX_SCREENSHOT_HEIGHT / max(1, $height));
        $targetWidth = max(1, (int) floor($width * $scale));
        $targetHeight = max(1, (int) floor($height * $scale));
        $resized = imagecreatetruecolor($targetWidth, $targetHeight);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        ob_start();
        imagejpeg($resized, null, 72);
        $jpeg = ob_get_clean();
        imagedestroy($resized);
        imagedestroy($image);

        return is_string($jpeg) ? 'data:image/jpeg;base64,'.base64_encode($jpeg) : null;
    }
}
