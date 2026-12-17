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

use Infection\Metrics\MetricsCalculator;
use Infection\Metrics\ResultsCollector;
use Infection\Mutant\DetectionStatus;
use Infection\Mutant\MutantExecutionResult;
use Infection\Mutator\Regex\PregQuote;
use Infection\Reporter\PerMutatorReporter;
use Infection\Tests\Mutant\MutantBuilder;
use Infection\Tests\Mutation\MutationBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PerMutatorReporter::class)]
final class PerMutatorReporterTest extends TestCase
{
    use CreateMetricsCalculator;
    use LineReporterAssertions;

    #[DataProvider('metricsProvider')]
    public function test_it_reports_correctly_with_mutations(
        MetricsCalculator $metricsCalculator,
        ResultsCollector $resultsCollector,
        string $expectedContents,
    ): void {
        $reporter = new PerMutatorReporter($metricsCalculator, $resultsCollector, 20);

        $this->assertReportedContentIs($expectedContents, $reporter);
    }

    public static function metricsProvider(): iterable
    {
        yield 'no mutations' => [
            new MetricsCalculator(2),
            new ResultsCollector(),
            <<<'TXT'
                # Effects per Mutator

                | Mutator | Mutations | Killed by Test Framework | Killed by Static Analysis | Escaped | Errors | Syntax Errors | Timed Out (Limit: 20 secs) | Skipped | Ignored | MSI (%s) | Covered MSI (%s) | Elapsed evaluation time excluding queue time min/avg/max | Elapsed evaluation time including queue time min/avg/max |
                | ------- | --------- | ------------------------ | ------------------------- | ------- | ------ | ------------- | -------------------------- | ------- | ------- | -------- | ---------------- | -------------------------------------------------------- | -------------------------------------------------------- |

                TXT,
        ];

        yield 'all mutations' => [
            self::createCompleteMetricsCalculator(),
            self::createCompleteResultsCollector(),
            <<<'TXT'
                # Effects per Mutator

                | Mutator   | Mutations | Killed by Test Framework | Killed by Static Analysis | Escaped | Errors | Syntax Errors | Timed Out (Limit: 20 secs) | Skipped | Ignored | MSI (%s) | Covered MSI (%s) | Elapsed evaluation time excluding queue time min/avg/max | Elapsed evaluation time including queue time min/avg/max |
                | --------- | --------- | ------------------------ | ------------------------- | ------- | ------ | ------------- | -------------------------- | ------- | ------- | -------- | ---------------- | -------------------------------------------------------- | -------------------------------------------------------- |
                | For_      |         8 |                        1 |                         0 |       1 |      1 |             1 |                          1 |       1 |       1 |    66.67 |            80.00 |                                                      n/a |                                                      n/a |
                | PregQuote |         9 |                        1 |                         1 |       1 |      1 |             1 |                          1 |       1 |       1 |    71.43 |            83.33 |                                                      n/a |                                                      n/a |

                TXT,
        ];

        yield 'PHPUnit escape followed by a PHPStan kill' => [
            new MetricsCalculator(2),
            self::createResultsWithEvaluationTimings(),
            <<<'TXT'
                # Effects per Mutator

                | Mutator   | Mutations | Killed by Test Framework | Killed by Static Analysis | Escaped | Errors | Syntax Errors | Timed Out (Limit: 20 secs) | Skipped | Ignored | MSI (%s) | Covered MSI (%s) | Elapsed evaluation time excluding queue time min/avg/max | Elapsed evaluation time including queue time min/avg/max | PHPStan Timings min/avg/max | PHPUnit Timings min/avg/max |
                | --------- | --------- | ------------------------ | ------------------------- | ------- | ------ | ------------- | -------------------------- | ------- | ------- | -------- | ---------------- | -------------------------------------------------------- | -------------------------------------------------------- | --------------------------- | --------------------------- |
                | For_      |         3 |                        1 |                         1 |       0 |      0 |             0 |                          0 |       0 |       0 |    66.67 |           100.00 |                                  0.00 / 1.25 / 2.50 secs |                                  0.00 / 3.00 / 6.00 secs |     0.50 / 0.50 / 0.50 secs |     0.00 / 1.00 / 2.00 secs |
                | PregQuote |         1 |                        1 |                         0 |       0 |      0 |             0 |                          0 |       0 |       0 |   100.00 |           100.00 |                                  3.00 / 3.00 / 3.00 secs |                                  4.00 / 4.00 / 4.00 secs |                         n/a |     3.00 / 3.00 / 3.00 secs |

                TXT,
        ];
    }

    private static function createResultsWithEvaluationTimings(): ResultsCollector
    {
        $mutant = MutantBuilder::withMinimalTestData()->build();
        $pregQuoteMutation = MutationBuilder::withMinimalTestData()
            ->withMutatorClass(PregQuote::class)
            ->withMutatorName('PregQuote')
            ->build()
        ;
        $pregQuoteMutant = MutantBuilder::withMinimalTestData()
            ->withMutation($pregQuoteMutation)
            ->build()
        ;

        $escapingAttempt = self::createCompletedReporterProcess(
            $mutant,
            'PHPUnit',
            'vendor/bin/phpunit',
            '',
            startedAt: 11.0,
            finishedAt: 13.0,
        );
        $staticAnalysisKill = self::createCompletedReporterProcess(
            $mutant,
            'PHPStan',
            'vendor/bin/phpstan',
            '',
            startedAt: 15.5,
            finishedAt: 16.0,
            status: DetectionStatus::KILLED_BY_STATIC_ANALYSIS,
        );
        $zeroTimeAttempt = self::createCompletedReporterProcess(
            $mutant,
            'PHPUnit',
            'vendor/bin/phpunit',
            '',
            startedAt: 10.0,
            finishedAt: 10.0,
            status: DetectionStatus::KILLED_BY_TESTS,
        );
        $pregQuoteTestKill = self::createCompletedReporterProcess(
            $pregQuoteMutant,
            'PHPUnit',
            'vendor/bin/phpunit',
            '',
            startedAt: 11.0,
            finishedAt: 14.0,
            status: DetectionStatus::KILLED_BY_TESTS,
        );

        $results = new ResultsCollector();
        $results->collect(
            MutantExecutionResult::createFromEvaluation(
                $mutant,
                DetectionStatus::KILLED_BY_STATIC_ANALYSIS,
                [$escapingAttempt, $staticAnalysisKill],
                scheduledAt: 10.0,
            ),
            MutantExecutionResult::createFromNonCoveredMutant($mutant),
            MutantExecutionResult::createFromEvaluation(
                $mutant,
                DetectionStatus::KILLED_BY_TESTS,
                [$zeroTimeAttempt],
                scheduledAt: 10.0,
            ),
            MutantExecutionResult::createFromEvaluation(
                $pregQuoteMutant,
                DetectionStatus::KILLED_BY_TESTS,
                [$pregQuoteTestKill],
                scheduledAt: 10.0,
            ),
        );

        return $results;
    }
}
