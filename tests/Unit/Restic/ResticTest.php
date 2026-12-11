<?php

declare(strict_types=1);

namespace Digitalist\OffsiteBackup\Tests\Unit\Restic;

use Digitalist\OffsiteBackup\Process\ProcessRunner;
use Digitalist\OffsiteBackup\Report\Reporter;
use Digitalist\OffsiteBackup\Report\RunReport;
use Digitalist\OffsiteBackup\Restic\Restic;
use Digitalist\OffsiteBackup\Tests\Support\TempDir;
use Digitalist\OffsiteBackup\Tests\Support\TestEnv;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

final class ResticTest extends TestCase
{
    public function testLockWarningsAreExtractedFromStderr(): void
    {
        $stderr = implode("\n", [
            'repository 1234abcd opened (version 2, compression level auto)',
            'using parent snapshot deadbeef',
            'unable to refresh lock: Access Denied',
            '{"message_type":"status","percent_done":0.5}',
            'Warning: lock file was removed by someone else',
            'Fatal: failed to refresh lock in time',
            'error while unlocking: remove lock failed',
            '',
        ]);
        self::assertSame([
            'unable to refresh lock: Access Denied',
            'Warning: lock file was removed by someone else',
            'Fatal: failed to refresh lock in time',
            'error while unlocking: remove lock failed',
        ], Restic::warningsIn($stderr));
        self::assertSame([], Restic::warningsIn(''));
        self::assertSame([], Restic::warningsIn("repository opened\nFiles: 3 new, 0 changed\n"));
    }

    public function testTimeoutGrowsByTheLockRetryWindow(): void
    {
        self::assertSame(600, Restic::timeoutWithLockWait(600, ''));
        self::assertSame(2400, Restic::timeoutWithLockWait(600, '30m'));
        self::assertSame(6000, Restic::timeoutWithLockWait(600, '1h30m'));
        self::assertSame(690, Restic::timeoutWithLockWait(600, '90s'));
        self::assertSame(600, Restic::timeoutWithLockWait(600, 'soon'), 'an unparsable window adds nothing');
    }

    public function testWarningsOfASuccessfulCommandReachTheReporter(): void
    {
        $report = new RunReport('check', 'proj', 'main', new \DateTimeImmutable('2026-12-11 10:00:00'));
        $output = new BufferedOutput();
        $reporter = new Reporter($report, $output, []);
        $restic = new Restic(new ProcessRunner(), __DIR__ . '/../../Support/fake-restic.sh', 'pw', 'key', 'secret', TempDir::create(), '', 7200, $reporter);
        TestEnv::set('FAKE_RESTIC_STDERR', "repository 1234abcd opened\nerror while unlocking: remove lock failed\nFiles: 1 new");
        try {
            $result = $restic->tryRun('local:/nowhere', ['check', '--read-data-subset', '5%']);
        } finally {
            TestEnv::unset('FAKE_RESTIC_STDERR');
        }
        self::assertTrue($result->ok());
        self::assertStringContainsString('WARNING restic check: error while unlocking: remove lock failed', $output->fetch());
        self::assertSame([['level' => 'warning', 'message' => 'restic check: error while unlocking: remove lock failed']], array_map(static fn (array $m): array => ['level' => $m['level'], 'message' => $m['message']], $report->messages()));
    }

    public function testWithoutAReporterWarningsAreDropped(): void
    {
        $restic = new Restic(new ProcessRunner(), __DIR__ . '/../../Support/fake-restic.sh', 'pw', 'key', 'secret', TempDir::create());
        TestEnv::set('FAKE_RESTIC_STDERR', 'error while unlocking: remove lock failed');
        try {
            self::assertTrue($restic->tryRun('local:/nowhere', ['snapshots'])->ok());
        } finally {
            TestEnv::unset('FAKE_RESTIC_STDERR');
        }
    }
}
