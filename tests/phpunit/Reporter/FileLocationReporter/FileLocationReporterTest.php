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

namespace Infection\Tests\Reporter\FileLocationReporter;

use Closure;
use Infection\FileSystem\DummyFileSystem;
use Infection\Framework\Str;
use Infection\Metrics\Percentage\PercentageThresholds;
use Infection\Report\ComposableReporter;
use Infection\Report\Framework\Writer\CollectingFileWriter;
use Infection\Report\Framework\Writer\FileWriter;
use Infection\Report\Framework\Writer\ReportFilePathCollector;
use Infection\Report\SVG\SvgBadgeDataProducer;
use Infection\Reporter\FederatedReporter;
use Infection\Reporter\FileLocationReporter;
use Infection\Reporter\FileReporter;
use Infection\Reporter\Reporter;
use Infection\Tests\Fixtures\Logger\FakeLogger;
use Infection\Tests\Fixtures\Reporter\DummyLineMutationTestingResultsReporter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

#[CoversClass(FileLocationReporter::class)]
final class FileLocationReporterTest extends TestCase
{
    public function test_it_only_lists_paths_from_the_current_report(): void
    {
        $collector = new ReportFilePathCollector();
        $collector->collect('previous.svg');

        $output = new BufferedOutput();

        $reporter = new FileLocationReporter(
            new InvokableReporter(),
            $output,
            null,
            $collector,
        );
        $reporter->report();

        $this->assertSame('', $output->fetch());
    }

    /**
     * @param Closure(OutputInterface, ReportFilePathCollector):Reporter $createDecoratedReporter
     */
    #[DataProvider('reporterProvider')]
    public function test_it_reports_the_generated_file_report_paths(
        Closure $createDecoratedReporter,
        ?int $numberOfShownMutations,
        string $expected,
    ): void {
        $output = new BufferedOutput();
        $collector = new ReportFilePathCollector();

        $reporter = new FileLocationReporter(
            $createDecoratedReporter($output, $collector),
            $output,
            $numberOfShownMutations,
            $collector,
        );

        $reporter->report();

        $actual = $output->fetch();

        $this->assertSame(
            $expected,
            Str::toUnixLineEndings($actual),
        );
    }

    public static function reporterProvider(): iterable
    {
        $nullReporterFactory = static fn (): InvokableReporter => new InvokableReporter();
        $helloWorldReporterFactory = static fn (OutputInterface $output): InvokableReporter => new InvokableReporter(
            static fn () => $output->writeln('Hello world!'),
        );

        yield 'no file reporter when all the mutations are shown' => [
            $nullReporterFactory,
            null,
            <<<'EOF'

                EOF,
        ];

        yield 'it invokes the decorated reporter' => [
            $helloWorldReporterFactory,
            null,
            <<<'EOF'
                Hello world!

                EOF,
        ];

        yield 'no file reporter when no mutations are shown' => [
            $nullReporterFactory,
            0,
            <<<'EOF'

                Note: to see escaped mutants run Infection with "--show-mutations=20" or configure file reporters.

                EOF,
        ];

        yield 'no file reporter when no mutations are shown with a decorated reporter outputting something' => [
            $helloWorldReporterFactory,
            0,
            <<<'EOF'
                Hello world!

                Note: to see escaped mutants run Infection with "--show-mutations=20" or configure file reporters.

                EOF,
        ];

        yield 'no file reporter when some mutations are shown' => [
            $nullReporterFactory,
            10,
            <<<'EOF'

                EOF,
        ];

        yield 'no file reporter when some mutations are shown with a decorated reporter outputting something' => [
            $helloWorldReporterFactory,
            10,
            <<<'EOF'
                Hello world!

                EOF,
        ];

        yield 'one file reporter when all the mutations are shown' => [
            static fn (OutputInterface $_output, ReportFilePathCollector $collector): FileReporter => new FileReporter(
                '/path/to/report.txt',
                new DummyFileSystem(),
                new DummyLineMutationTestingResultsReporter([]),
                new FakeLogger(),
                $collector,
            ),
            null,
            <<<'EOF'

                Generated Reports:
                         - /path/to/report.txt

                EOF,
        ];

        yield 'one file reporter when no mutations are shown' => [
            static fn (OutputInterface $_output, ReportFilePathCollector $collector): FileReporter => new FileReporter(
                '/path/to/report.txt',
                new DummyFileSystem(),
                new DummyLineMutationTestingResultsReporter([]),
                new FakeLogger(),
                $collector,
            ),
            0,
            <<<'EOF'

                Generated Reports:
                         - /path/to/report.txt

                EOF,
        ];

        yield 'one file reporter when some mutations are shown' => [
            static fn (OutputInterface $_output, ReportFilePathCollector $collector): FileReporter => new FileReporter(
                '/path/to/report.txt',
                new DummyFileSystem(),
                new DummyLineMutationTestingResultsReporter([]),
                new FakeLogger(),
                $collector,
            ),
            10,
            <<<'EOF'

                Generated Reports:
                         - /path/to/report.txt

                EOF,
        ];

        yield 'one file reporter with a relative path' => [
            static fn (OutputInterface $_output, ReportFilePathCollector $collector): FileReporter => new FileReporter(
                'relative-path/to/report.txt',
                new DummyFileSystem(),
                new DummyLineMutationTestingResultsReporter([]),
                new FakeLogger(),
                $collector,
            ),
            0,
            <<<'EOF'

                Generated Reports:
                         - relative-path/to/report.txt

                EOF,
        ];

        yield 'nominal' => [
            static fn (OutputInterface $output, ReportFilePathCollector $collector): FederatedReporter => new FederatedReporter(
                new InvokableReporter(
                    static fn () => $output->writeln('DecoratedReporter #1'),
                ),
                new FederatedReporter(
                    new FileReporter(
                        'report1.txt',
                        new DummyFileSystem(),
                        new DummyLineMutationTestingResultsReporter([]),
                        new FakeLogger(),
                        $collector,
                    ),
                    new FileReporter(
                        'report2.txt',
                        new DummyFileSystem(),
                        new DummyLineMutationTestingResultsReporter([]),
                        new FakeLogger(),
                        $collector,
                    ),
                    new ComposableReporter(
                        new SvgBadgeDataProducer(
                            static fn (): float => 0.,
                            PercentageThresholds::create(),
                            'mutation score',
                        ),
                        new CollectingFileWriter(
                            new FileWriter(new DummyFileSystem(), 'badge.svg'),
                            $collector,
                        ),
                    ),
                    new InvokableReporter(
                        static fn () => $output->writeln('DecoratedReporter #2'),
                    ),
                ),
                new FileReporter(
                    'report3.txt',
                    new DummyFileSystem(),
                    new DummyLineMutationTestingResultsReporter([]),
                    new FakeLogger(),
                    $collector,
                ),
                new InvokableReporter(
                    static fn () => $output->writeln('DecoratedReporter #3'),
                ),
            ),
            null,
            <<<'EOF'
                DecoratedReporter #1
                DecoratedReporter #2
                DecoratedReporter #3

                Generated Reports:
                         - report1.txt
                         - report2.txt
                         - badge.svg
                         - report3.txt

                EOF,
        ];
    }
}
