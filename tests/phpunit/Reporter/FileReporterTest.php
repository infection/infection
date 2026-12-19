<?php
/**
 * This code is licensed under the BSD 3-Clause License.
 *
 * Copyright (c) 2017, Maks Rafalko
 * All rights reserved.
 *
 * Redistribution and use in source and binary forms, with or without
 * modification, are permitted provided that the following conditions are met:
 *
 * * Redistributions of source code must retain the above copyright notice, this
 *   list of conditions and the following disclaimer.
 *
 * * Redistributions in binary form must reproduce the above copyright notice,
 *   this list of conditions and the following disclaimer in the documentation
 *   and/or other materials provided with the distribution.
 *
 * * Neither the name of the copyright holder nor the names of its
 *   contributors may be used to endorse or promote products derived from
 *   this software without specific prior written permission.
 *
 * THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS"
 * AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE
 * IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
 * DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT HOLDER OR CONTRIBUTORS BE LIABLE
 * FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL
 * DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR
 * SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER
 * CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY,
 * OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE
 * OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
 */

declare(strict_types=1);

namespace Infection\Tests\Reporter;

use Infection\FileSystem\DummyFileSystem;
use Infection\Framework\Str;
use Infection\Report\Framework\Writer\ReportFilePathCollector;
use Infection\Reporter\FederatedReporter;
use Infection\Reporter\FileLocationReporter;
use Infection\Reporter\FileReporter;
use Infection\Tests\FileSystem\FileSystemTestCase;
use Infection\Tests\Fixtures\Reporter\DummyLineMutationTestingResultsReporter;
use Infection\Tests\Logger\DummyLogger;
use const PHP_EOL;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LogLevel;
use function Safe\ob_get_clean;
use function Safe\ob_start;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

#[AllowMockObjectsWithoutExpectations]
#[Group('integration')]
#[CoversClass(ReportFilePathCollector::class)]
#[CoversClass(FileLocationReporter::class)]
#[CoversClass(FileReporter::class)]
final class FileReporterTest extends FileSystemTestCase
{
    private const string LOG_FILE_PATH = '/path/to/text.log';

    private MockObject&Filesystem $fileSystemMock;

    private DummyLogger $logger;

    private ReportFilePathCollector $collector;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fileSystemMock = $this->createMock(Filesystem::class);
        $this->logger = new DummyLogger();
        $this->collector = new ReportFilePathCollector();
    }

    public function test_it_reports_the_correct_lines_with_no_mutations(): void
    {
        $expectedContent = <<<'TXT'
            foo
            bar
            TXT;

        $expectedContent = Str::toSystemLineEndings($expectedContent);

        $this->fileSystemMock
            ->expects($this->once())
            ->method('dumpFile')
            ->with(self::LOG_FILE_PATH, $expectedContent)
        ;

        $reporter = new FileReporter(
            self::LOG_FILE_PATH,
            $this->fileSystemMock,
            new DummyLineMutationTestingResultsReporter(['foo', 'bar']),
            $this->logger,
            $this->collector,
        );

        $reporter->report();

        $this->assertSame([self::LOG_FILE_PATH], $this->collector->getFilePaths());
        $this->assertSame([], $this->logger->getLogs());
    }

    public function test_it_can_log_on_valid_streams(): void
    {
        $reporter = new FileReporter(
            'php://stdout',
            $this->fileSystemMock,
            new DummyLineMutationTestingResultsReporter([]),
            $this->logger,
            $this->collector,
        );

        $reporter->report();

        $this->assertSame([], $this->collector->getFilePaths());
        $this->assertFalse($this->collector->hasAttemptedWrite());
        $this->assertSame([], $this->logger->getLogs());
    }

    public function test_it_can_log_on_php_output_stream(): void
    {
        $reporter = new FileReporter(
            'php://output',
            $this->fileSystemMock,
            new DummyLineMutationTestingResultsReporter(['foo', 'bar']),
            $this->logger,
            $this->collector,
        );

        ob_start();

        $reporter->report();

        $this->assertSame('foo' . PHP_EOL . 'bar', ob_get_clean());
        $this->assertSame([], $this->logger->getLogs());
    }

    public function test_it_cannot_log_on_invalid_streams(): void
    {
        $reporter = new FileReporter(
            'php://memory',
            $this->fileSystemMock,
            new DummyLineMutationTestingResultsReporter(['foo', 'bar']),
            $this->logger,
            $this->collector,
        );

        $reporter->report();

        $this->assertSame(
            [
                [
                    LogLevel::ERROR,
                    '<error>The only streams supported are "php://stdout", "php://stderr", "php://output". Got "php://memory"</error>',
                    [],
                ],
            ],
            $this->logger->getLogs(),
        );
    }

    public function test_it_fails_if_cannot_write_file(): void
    {
        $this->fileSystemMock
            ->expects($this->once())
            ->method('dumpFile')
            ->with(self::LOG_FILE_PATH, $this->anything())
            ->willThrowException(new IOException('Cannot write in directory X'))
        ;

        $reporter = new FileReporter(
            self::LOG_FILE_PATH,
            $this->fileSystemMock,
            new DummyLineMutationTestingResultsReporter([]),
            $this->logger,
            $this->collector,
        );

        $reporter->report();

        $this->assertSame([], $this->collector->getFilePaths());
        $this->assertSame(
            [
                [
                    LogLevel::ERROR,
                    '<error>Cannot write in directory X</error>',
                    [],
                ],
            ],
            $this->logger->getLogs(),
        );
    }

    #[DataProvider('failedWriteProvider')]
    public function test_it_omits_paths_after_failed_writes(bool $withSuccessfulReport, string $expected): void
    {
        $this->fileSystemMock
            ->expects($this->exactly(2))
            ->method('dumpFile')
            ->willReturnOnConsecutiveCalls(
                null,
                $this->throwException(new IOException('Cannot write the report.')),
            )
        ;

        $failedReporter = new FileReporter(
            'failed.txt',
            $this->fileSystemMock,
            new DummyLineMutationTestingResultsReporter([]),
            $this->logger,
            $this->collector,
        );
        $fileReporters = [$failedReporter];

        if ($withSuccessfulReport) {
            $fileReporters[] = new FileReporter(
                'written.txt',
                new DummyFileSystem(),
                new DummyLineMutationTestingResultsReporter([]),
                $this->logger,
                $this->collector,
            );
        }

        $output = new BufferedOutput();
        $reporter = new FileLocationReporter(new FederatedReporter(...$fileReporters), $output, 0, $this->collector);

        $reporter->report();
        $output->fetch();

        $reporter->report();
        $actual = $output->fetch();

        $this->assertSame($expected, Str::toUnixLineEndings($actual));
    }

    public static function failedWriteProvider(): iterable
    {
        yield 'only one write failed' => [
            true,
            <<<'EOF'

                Generated Reports:
                         - written.txt

                EOF,
        ];

        yield 'the only write failed' => [false, ''];
    }
}
