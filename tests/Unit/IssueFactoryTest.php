<?php

namespace Tests\Unit;

use App\Models\TestRun;
use App\Services\IssueFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IssueFactoryTest extends TestCase
{
    public static function issueTypes(): array
    {
        return [
            'internal broken link' => ['broken_link', ['external' => false], null, 'medium'],
            'external broken link' => ['broken_link', ['external' => true], null, 'low'],
            'console error in main feature' => ['console_error', ['main_feature_failed' => true], null, 'high'],
            'console warning' => ['console_error', ['level' => 'warning'], null, 'low'],
            'failed request 404' => ['failed_request', [], 404, 'medium'],
            'HTTP 503' => ['http_error', [], 503, 'high'],
            'redirect loop' => ['redirect_loop', [], null, 'high'],
        ];
    }

    #[DataProvider('issueTypes')]
    public function test_creates_informative_issue_with_expected_severity(string $type, array $detail, ?int $status, string $severity): void
    {
        $testRun = new TestRun;
        $testRun->id = 17;

        $issue = (new IssueFactory)->make($testRun, [
            'type' => $type,
            'message' => 'Pesan teknis untuk pengujian.',
            'status' => $status,
            'detail' => $detail,
        ]);

        $this->assertNotSame('', $issue->title);
        $this->assertNotSame('', $issue->explanation);
        $this->assertNotSame('', $issue->suggested_fix);
        $this->assertContains($issue->severity, ['low', 'medium', 'high']);
        $this->assertSame($severity, $issue->severity);
    }
}
