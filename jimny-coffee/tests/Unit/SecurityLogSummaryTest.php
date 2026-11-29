<?php

namespace Tests\Unit;

use App\Support\SecurityEvent;
use App\Support\SecurityEventLogger;
use App\Support\SecurityLogSummary;
use PHPUnit\Framework\TestCase;

final class SecurityLogSummaryTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'jimny-summary-'.bin2hex(random_bytes(12));
        self::assertTrue(mkdir($this->directory, 0700));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            if (is_file($file) || is_link($file)) { unlink($file); }
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    public function test_summary_counts_only_known_events_and_never_returns_context(): void
    {
        $logger = new SecurityEventLogger($this->directory.'/security.log', 30, 'test-key');
        self::assertTrue($logger->write(SecurityEvent::LoginFailed, null, 812345, 'owner'));
        self::assertTrue($logger->write(SecurityEvent::AiBusy));
        file_put_contents($this->directory.'/laravel.log', "PRIVATE_SENTINEL\n");
        $summary = SecurityLogSummary::read($this->directory);
        self::assertTrue($summary['complete']);
        self::assertSame(1, $summary['files_read']);
        self::assertSame(2, $summary['records_counted']);
        self::assertSame(1, $summary['events']['auth.login_failed']);
        self::assertSame(1, $summary['events']['jsa.inference_busy']);
        self::assertStringNotContainsString('812345', json_encode($summary));
        self::assertStringNotContainsString('PRIVATE_SENTINEL', json_encode($summary));
    }

    public function test_malformed_unknown_and_partial_records_are_flagged(): void
    {
        file_put_contents($this->directory.'/security-2000-01-01.log',
            "not-json SECRET_SENTINEL\n".json_encode(['channel'=>'security','message'=>'unknown','context'=>['schema_version'=>1]])."\n".'partial');
        $summary = SecurityLogSummary::read($this->directory);
        self::assertFalse($summary['complete']);
        self::assertSame(3, $summary['invalid_records']);
        self::assertSame(0, $summary['records_counted']);
        self::assertStringNotContainsString('SECRET_SENTINEL', json_encode($summary));
    }

    public function test_byte_budget_and_missing_directory_are_explicit(): void
    {
        file_put_contents($this->directory.'/security-2000-01-01.log', str_repeat('x', 50));
        $summary = SecurityLogSummary::read($this->directory, 10);
        self::assertFalse($summary['complete']);
        self::assertSame(0, $summary['records_counted']);
        self::assertFalse(SecurityLogSummary::read($this->directory.'/missing')['complete']);
    }

    public function test_rotation_retains_configured_daily_file_count(): void
    {
        foreach (['2000-01-01','2000-01-02','2000-01-03'] as $date) {
            file_put_contents($this->directory.'/security-'.$date.'.log', "old\n");
        }
        $other = $this->directory.'/laravel.log';
        file_put_contents($other, 'unchanged');
        $logger = new SecurityEventLogger($this->directory.'/security.log', 2, 'test-key');
        self::assertTrue($logger->write(SecurityEvent::AiBusy));
        self::assertCount(2, glob($this->directory.'/security-*.log'));
        self::assertSame('unchanged', file_get_contents($other));
    }
}
