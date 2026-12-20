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

use Infection\Metrics\ResultsCollector;
use Infection\Mutant\DetectionStatus;
use Infection\Mutant\MutantExecutionResult;
use Infection\Mutator\Loop\For_;
use Infection\Reporter\GitHubAnnotationsReporter;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GitHubAnnotationsReporter::class)]
final class GitHubAnnotationsReporterTest extends TestCase
{
    use CreateMetricsCalculator;

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();

        self::resetOriginalFilePrefix();
    }

    /**
     * @param string[] $expectedLines
     */
    #[DataProvider('metricsProvider')]
    public function test_it_reports_correctly_with_mutations(
        ResultsCollector $resultsCollector,
        array $expectedLines,
    ): void {
        $reporter = new GitHubAnnotationsReporter(
            $resultsCollector,
            '/path/to/project',
        );

        $this->assertSame($expectedLines, $reporter->getLines());
    }

    public static function metricsProvider(): iterable
    {
        yield 'no mutations' => [
            new ResultsCollector(),
            [],
        ];

        yield 'all mutations' => [
            self::createCompleteResultsCollector(),
            [
                "::warning file=foo/bar,line=9::Escaped Mutant for Mutator \"PregQuote\":%0A%0A--- Original%0A+++ New%0A@@ @@%0A%0A- echo 'original';%0A+ echo 'escaped#1';%0A\n",
                "::warning file=foo/bar,line=10::Escaped Mutant for Mutator \"For_\":%0A%0A--- Original%0A+++ New%0A@@ @@%0A%0A- echo 'original';%0A+ echo 'escaped#0';%0A\n",
            ],
        ];

        yield 'reserved GitHub command data characters' => [
            self::createResultsCollector(
                self::createMutantExecutionResult(
                    0,
                    For_::class,
                    DetectionStatus::ESCAPED,
                    'unused',
                    mutantDiff: "%\r\n::error::Injected",
                ),
            ),
            [
                "::warning file=foo/bar,line=10::Escaped Mutant for Mutator \"For_\":%0A%0A%25%0D%0A::error::Injected\n",
            ],
        ];

        yield 'reserved GitHub command property characters' => [
            self::createResultsCollector(
                self::createMutantExecutionResult(
                    0,
                    For_::class,
                    DetectionStatus::ESCAPED,
                    'unused',
                    mutantDiff: 'diff',
                    originalFilePath: "/path/to/project/foo%,:\r\nfoo/bar",
                ),
            ),
            [
                "::warning file=foo%25%2C%3A%0D%0Afoo/bar,line=10::Escaped Mutant for Mutator \"For_\":%0A%0Adiff\n",
            ],
        ];
    }

    public function test_it_reports_correctly_with_custom_github_workspace(): void
    {
        self::setOriginalFilePrefix('/custom/project/dir/');

        $resultsCollector = self::createCompleteResultsCollector();

        $reporter = new GitHubAnnotationsReporter($resultsCollector, '/custom/project/dir/');

        $this->assertStringContainsString('warning file=foo/bar', $reporter->getLines()[0]);
    }

    private static function createResultsCollector(MutantExecutionResult ...$executionResults): ResultsCollector
    {
        $resultsCollector = new ResultsCollector();
        $resultsCollector->collect(...$executionResults);

        return $resultsCollector;
    }
}
