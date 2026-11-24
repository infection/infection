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

namespace Infection\Tests\Mutant;

use Infection\AbstractTestFramework\Coverage\TestLocation;
use Infection\AbstractTestFramework\TestFrameworkAdapter;
use Infection\Mutant\DetectionStatus;
use Infection\Mutant\TestSuiteMutantDetectionStatusResolver;
use Infection\Process\DryRunProcess;
use Infection\Process\MutantProcess;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use Infection\TestFramework\Legacy\LegacyMutantDetectionStatusResolver;
use Infection\Tests\Mutation\MutationBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TestSuiteMutantDetectionStatusResolver::class)]
final class TestSuiteMutantDetectionStatusResolverTest extends TestCase
{
    public function test_an_uncovered_mutant_takes_precedence_over_a_timeout(): void
    {
        $mutant = MutantBuilder::withMinimalTestData()->build();
        $frameworkResolver = $this->createMock(MutantProcessDetectionStatusResolver::class);
        $frameworkResolver->expects($this->never())->method('tryToResolve');

        $resolver = new TestSuiteMutantDetectionStatusResolver($frameworkResolver, $mutant, 10.0);

        $detectionStatus = $resolver->tryToResolve('test output', '', 17, true, null);

        $this->assertSame(DetectionStatus::NOT_COVERED, $detectionStatus);
    }

    #[DataProvider('timeoutProvider')]
    public function test_only_an_expected_timeout_skips_a_covered_mutant(
        ?float $timeout,
        bool $timedOut,
        DetectionStatus $expected,
    ): void {
        $mutation = MutationBuilder::withMinimalTestData()
            ->withTests([
                new TestLocation('FooTest::test_foo', '/path/to/FooTest.php', 4.0),
                new TestLocation('BarTest::test_bar', '/path/to/BarTest.php', 6.0),
            ])
            ->build()
        ;
        $mutant = MutantBuilder::withMinimalTestData()->withMutation($mutation)->build();
        $frameworkResolver = $this->createMock(MutantProcessDetectionStatusResolver::class);

        if ($expected === DetectionStatus::SKIPPED) {
            $frameworkResolver
                ->expects($this->never())
                ->method('tryToResolve')
            ;
        } else {
            $frameworkResolver
                ->expects($this->once())
                ->method('tryToResolve')
                ->with('test output', '', 17, $timedOut, null)
                ->willReturn($expected)
            ;
        }

        $resolver = new TestSuiteMutantDetectionStatusResolver($frameworkResolver, $mutant, $timeout);

        $detectionStatus = $resolver->tryToResolve('test output', '', 17, $timedOut, null);

        $this->assertSame($expected, $detectionStatus);
    }

    public static function timeoutProvider(): iterable
    {
        yield 'no process timeout' => [null, true, DetectionStatus::TIMED_OUT];

        yield 'tests are expected to fit in the timeout' => [11.0, true, DetectionStatus::TIMED_OUT];

        yield 'tests are expected to take exactly the timeout' => [10.0, true, DetectionStatus::SKIPPED];

        yield 'tests are expected to exceed the timeout' => [9.0, true, DetectionStatus::SKIPPED];

        yield 'tests completed despite being expected to exceed the timeout' => [9.0, false, DetectionStatus::KILLED_BY_TESTS];
    }

    public function test_it_reports_a_dry_run_attempt_as_escaped(): void
    {
        $adapter = $this->createMock(TestFrameworkAdapter::class);
        $adapter
            ->expects($this->once())
            ->method('testsPass')
            ->with(DryRunProcess::PASSING_TEST_OUTPUT)
            ->willReturn(true)
        ;

        $mutant = MutantBuilder::withCompleteTestData()->build();
        $dryRunProcess = new DryRunProcess(['phpunit']);

        $resolver = new TestSuiteMutantDetectionStatusResolver(
            new LegacyMutantDetectionStatusResolver($adapter),
            $mutant,
            $dryRunProcess->getTimeout(),
        );

        $process = new MutantProcess(
            $dryRunProcess,
            $mutant,
            'PHPUnit',
            $resolver,
            includeErrorOutput: false,
        );

        $dryRunProcess->start();
        $process->markAsFinished(1.0);

        $this->assertSame(DetectionStatus::ESCAPED, $process->getResult());
        $this->assertSame(DryRunProcess::PASSING_TEST_OUTPUT, $process->getResultOutput());
        $this->assertSame(0.0, $process->getWallTimeInSeconds());
    }
}
