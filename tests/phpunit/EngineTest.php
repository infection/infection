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

namespace Infection\Tests;

use Infection\Configuration\Configuration;
use Infection\Engine;
use Infection\Event\EventDispatcher\EventDispatcher;
use Infection\Event\Events\Application\ApplicationExecutionWasFinished;
use Infection\Metrics\MaxEscapedMutantsReached;
use Infection\Metrics\MaxTimeoutCountReached;
use Infection\Metrics\MaxTimeoutsChecker;
use Infection\Metrics\MetricsCalculator;
use Infection\Metrics\MinMsiChecker;
use Infection\Metrics\MinMsiCheckFailed;
use Infection\Mutation\MutationGenerator;
use Infection\Process\Runner\MutationTestingRunner;
use Infection\Source\PreloadedSourceChecker;
use Infection\StaticAnalysis\StaticAnalysisToolTypes;
use Infection\TestFramework\Contracts\InitialRunResults;
use Infection\TestFramework\Contracts\StaticAnalysisTestFramework;
use Infection\TestFramework\Contracts\TestFramework;
use Infection\TestFramework\NullStaticAnalysisTestFramework;
use Infection\Tests\Configuration\ConfigurationBuilder;
use Override;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[AllowMockObjectsWithoutExpectations]
#[CoversClass(Engine::class)]
final class EngineTest extends TestCase
{
    private MockObject&TestFramework $testFramework;

    private MockObject&EventDispatcher $eventDispatcher;

    private MockObject&MutationGenerator $mutationGenerator;

    private MockObject&MutationTestingRunner $mutationTestingRunner;

    private MockObject&MinMsiChecker $minMsiChecker;

    private MockObject&MaxTimeoutsChecker $maxTimeoutsChecker;

    private MockObject&MetricsCalculator $metricsCalculator;

    private PreloadedSourceChecker $preloadedSourceChecker;

    #[Override]
    protected function setUp(): void
    {
        $this->testFramework = $this->createMock(TestFramework::class);
        $this->eventDispatcher = $this->createMock(EventDispatcher::class);
        $this->mutationGenerator = $this->createMock(MutationGenerator::class);
        $this->mutationTestingRunner = $this->createMock(MutationTestingRunner::class);
        $this->minMsiChecker = $this->createMock(MinMsiChecker::class);
        $this->maxTimeoutsChecker = $this->createMock(MaxTimeoutsChecker::class);
        $this->metricsCalculator = $this->createMock(MetricsCalculator::class);
        $this->preloadedSourceChecker = new PreloadedSourceChecker('');
    }

    public function test_initial_test_run_fails(): void
    {
        $exception = new RuntimeException('Initial run failed');

        $this->testFramework
            ->expects($this->once())
            ->method('checkRequirements')
        ;

        $this->testFramework
            ->expects($this->once())
            ->method('executeInitialRun')
            ->willThrowException($exception)
        ;

        $this->mutationGenerator->expects($this->never())->method($this->anything());
        $this->mutationTestingRunner->expects($this->never())->method($this->anything());
        $this->eventDispatcher->expects($this->never())->method($this->anything());

        $this->expectExceptionObject($exception);

        $this->createEngine()->execute();
    }

    public function test_initial_test_run_succeeds(): void
    {
        $initialRunResults = new InitialRunResults('testing', 10.0);

        $this->testFramework
            ->expects($this->once())
            ->method('checkRequirements')
        ;

        $this->testFramework
            ->expects($this->once())
            ->method('executeInitialRun')
            ->willReturn($initialRunResults)
        ;

        $this->mutationGenerator
            ->expects($this->once())
            ->method('generate')
            ->with(false)
            ->willReturn([])
        ;

        $this->mutationTestingRunner
            ->expects($this->once())
            ->method('run')
            ->with([])
        ;

        $this->minMsiChecker
            ->expects($this->once())
            ->method('checkMetrics')
            ->with(1000, 2.0, 3.0)
        ;

        $this->metricsCalculator
            ->expects($this->once())
            ->method('getTestedMutantsCount')
            ->willReturn(1000)
        ;
        $this->metricsCalculator
            ->expects($this->once())
            ->method('getMutationScoreIndicator')
            ->willReturn(2.0)
        ;
        $this->metricsCalculator
            ->expects($this->once())
            ->method('getCoveredCodeMutationScoreIndicator')
            ->willReturn(3.0)
        ;

        $this->eventDispatcher
            ->expects($this->once())
            ->method('dispatch')
            ->with($this->isInstanceOf(ApplicationExecutionWasFinished::class))
        ;

        $this->createEngine()->execute();
    }

    #[DataProvider('skipInitialTestsProvider')]
    public function test_it_executes_static_analysis_before_mutation_generation(bool $skipInitialTests): void
    {
        $config = ConfigurationBuilder::withMinimalTestData()
            ->withSkipInitialTests($skipInitialTests)
            ->withStaticAnalysisTool(StaticAnalysisToolTypes::PHPSTAN)
            ->withUncovered(true)
            ->build()
        ;

        $initialRunResults = new InitialRunResults('test output', 20.0);
        $callOrder = [];

        $this->testFramework
            ->expects($this->once())
            ->method('checkRequirements')
            ->willReturnCallback(static function () use (&$callOrder): void {
                $callOrder[] = 'testRequirements';
            })
        ;
        $this->testFramework
            ->expects($skipInitialTests ? $this->never() : $this->once())
            ->method('executeInitialRun')
            ->willReturnCallback(static function () use (&$callOrder, $initialRunResults): InitialRunResults {
                $callOrder[] = 'initialTests';

                return $initialRunResults;
            })
        ;

        $initialStaticAnalysis = $this->createMock(StaticAnalysisTestFramework::class);
        $initialStaticAnalysis
            ->expects($this->once())
            ->method('checkRequirements')
            ->willReturnCallback(static function () use (&$callOrder): void {
                $callOrder[] = 'staticAnalysisRequirements';
            })
        ;
        $initialStaticAnalysis
            ->expects($this->once())
            ->method('executeInitialRun')
            ->willReturnCallback(static function () use (&$callOrder): InitialRunResults {
                $callOrder[] = 'staticAnalysis';

                return new InitialRunResults('static analysis output', null);
            })
        ;

        $this->mutationGenerator
            ->expects($this->once())
            ->method('generate')
            ->willReturnCallback(static function () use (&$callOrder): array {
                $callOrder[] = 'generate';

                return [];
            })
        ;

        $this->mutationTestingRunner
            ->expects($this->once())
            ->method('run')
            ->with([])
        ;

        $this->minMsiChecker
            ->expects($this->once())
            ->method('checkMetrics')
            ->with(100, 80.0, 85.0)
        ;

        $this->metricsCalculator
            ->method('getTestedMutantsCount')
            ->willReturn(100)
        ;
        $this->metricsCalculator
            ->method('getMutationScoreIndicator')
            ->willReturn(80.0)
        ;
        $this->metricsCalculator
            ->method('getCoveredCodeMutationScoreIndicator')
            ->willReturn(85.0)
        ;

        $engine = $this->createEngine(
            $config,
            $initialStaticAnalysis,
        );

        $engine->execute();

        $expectedCallOrder = ['staticAnalysisRequirements', 'testRequirements'];

        if (!$skipInitialTests) {
            $expectedCallOrder[] = 'initialTests';
        }

        $expectedCallOrder[] = 'staticAnalysis';
        $expectedCallOrder[] = 'generate';

        $this->assertSame(
            $expectedCallOrder,
            $callOrder,
            'Requirements must be checked before initial runs, and static analysis must run before mutation generation.',
        );
    }

    public function test_it_stops_when_static_analysis_requirements_are_not_satisfied(): void
    {
        $this->testFramework
            ->expects($this->never())
            ->method('executeInitialRun')
        ;

        $failure = new RuntimeException('Unsupported static analyser version.');
        $staticAnalysis = $this->createMock(StaticAnalysisTestFramework::class);
        $staticAnalysis
            ->expects($this->once())
            ->method('checkRequirements')
            ->willThrowException($failure)
        ;
        $staticAnalysis
            ->expects($this->never())
            ->method('executeInitialRun')
        ;
        $this->mutationGenerator
            ->expects($this->never())
            ->method('generate')
        ;

        $this->expectExceptionObject($failure);

        $this->createEngine(staticAnalysisTestFramework: $staticAnalysis)->execute();
    }

    public static function skipInitialTestsProvider(): iterable
    {
        yield 'initial tests run' => [false];

        yield 'initial tests skipped' => [true];
    }

    public function test_it_runs_mutation_testing_when_initial_tests_are_skipped(): void
    {
        $config = ConfigurationBuilder::withMinimalTestData()
            ->withSkipInitialTests(true)
            ->withUncovered(true)
            ->build()
        ;

        $this->testFramework
            ->expects($this->once())
            ->method('checkRequirements')
        ;

        $this->testFramework
            ->expects($this->never())
            ->method('executeInitialRun')
        ;

        $this->mutationGenerator
            ->method('generate')
            ->willReturn([])
        ;

        $this->metricsCalculator
            ->method('getTestedMutantsCount')
            ->willReturn(0)
        ;
        $this->metricsCalculator
            ->method('getMutationScoreIndicator')
            ->willReturn(0.0)
        ;
        $this->metricsCalculator
            ->method('getCoveredCodeMutationScoreIndicator')
            ->willReturn(0.0)
        ;

        $this->createEngine($config)->execute();
    }

    public function test_max_timeouts_checker_receives_correct_timed_out_count(): void
    {
        $config = ConfigurationBuilder::withMinimalTestData()
            ->withSkipInitialTests(true)
            ->withUncovered(true)
            ->build()
        ;

        $this->mutationGenerator
            ->method('generate')
            ->willReturn([])
        ;

        $this->metricsCalculator
            ->expects($this->once())
            ->method('getTimedOutCount')
            ->willReturn(42)
        ;
        $this->metricsCalculator
            ->method('getTestedMutantsCount')
            ->willReturn(0)
        ;
        $this->metricsCalculator
            ->method('getMutationScoreIndicator')
            ->willReturn(0.0)
        ;
        $this->metricsCalculator
            ->method('getCoveredCodeMutationScoreIndicator')
            ->willReturn(0.0)
        ;

        $this->maxTimeoutsChecker
            ->expects($this->once())
            ->method('checkTimeouts')
            ->with(42)
        ;

        $this->createEngine($config)->execute();
    }

    public function test_application_execution_was_finished_is_dispatched_when_max_timeouts_checker_throws(): void
    {
        $config = ConfigurationBuilder::withMinimalTestData()
            ->withSkipInitialTests(true)
            ->withUncovered(true)
            ->build()
        ;

        $this->mutationGenerator
            ->method('generate')
            ->willReturn([])
        ;

        $this->metricsCalculator
            ->method('getTimedOutCount')
            ->willReturn(100)
        ;

        $this->maxTimeoutsChecker
            ->method('checkTimeouts')
            ->willThrowException(MaxTimeoutCountReached::create(10, 100))
        ;

        $this->eventDispatcher
            ->expects($this->once())
            ->method('dispatch')
            ->with($this->isInstanceOf(ApplicationExecutionWasFinished::class))
        ;

        $this->expectException(MaxTimeoutCountReached::class);

        $this->createEngine($config)->execute();
    }

    public function test_application_execution_was_finished_is_dispatched_when_min_msi_checker_throws(): void
    {
        $config = ConfigurationBuilder::withMinimalTestData()
            ->withSkipInitialTests(true)
            ->withUncovered(true)
            ->build()
        ;

        $this->mutationGenerator
            ->method('generate')
            ->willReturn([])
        ;

        $this->mutationTestingRunner
            ->expects($this->once())
            ->method('run')
            ->with([])
        ;

        $this->minMsiChecker
            ->expects($this->once())
            ->method('checkMetrics')
            ->with(100, 50.0, 55.0)
            ->willThrowException(MinMsiCheckFailed::createForMsi(80.0, 50.0))
        ;
        $this->metricsCalculator
            ->method('getTimedOutCount')
            ->willReturn(0)
        ;
        $this->metricsCalculator
            ->method('getTestedMutantsCount')
            ->willReturn(100)
        ;
        $this->metricsCalculator
            ->method('getMutationScoreIndicator')
            ->willReturn(50.0)
        ;
        $this->metricsCalculator
            ->method('getCoveredCodeMutationScoreIndicator')
            ->willReturn(55.0)
        ;

        $this->eventDispatcher
            ->expects($this->once())
            ->method('dispatch')
            ->with($this->isInstanceOf(ApplicationExecutionWasFinished::class))
        ;

        $this->expectException(MinMsiCheckFailed::class);

        $this->createEngine($config)->execute();
    }

    public function test_it_fails_without_checking_the_metrics_when_the_maximum_number_of_escaped_mutants_is_reached(): void
    {
        $config = ConfigurationBuilder::withMinimalTestData()
            ->withSkipInitialTests(true)
            ->withUncovered(true)
            ->withMaxEscapedMutants(2)
            ->build()
        ;

        $this->mutationGenerator
            ->method('generate')
            ->willReturn([])
        ;

        $this->metricsCalculator
            ->expects($this->once())
            ->method('getEscapedCount')
            ->willReturn(2)
        ;

        $this->maxTimeoutsChecker
            ->expects($this->never())
            ->method('checkTimeouts')
        ;

        $this->minMsiChecker
            ->expects($this->never())
            ->method('checkMetrics')
        ;

        $this->eventDispatcher
            ->expects($this->once())
            ->method('dispatch')
            ->with($this->isInstanceOf(ApplicationExecutionWasFinished::class))
        ;

        $this->expectExceptionObject(MaxEscapedMutantsReached::create(2));

        $this->createEngine($config)->execute();
    }

    #[DataProvider('belowMaxEscapedMutantsProvider')]
    public function test_it_checks_the_metrics_when_the_maximum_number_of_escaped_mutants_is_not_reached(
        ?int $maxEscapedMutants,
        int $escapedCount,
    ): void {
        $config = ConfigurationBuilder::withMinimalTestData()
            ->withSkipInitialTests(true)
            ->withUncovered(true)
            ->withMaxEscapedMutants($maxEscapedMutants)
            ->build()
        ;

        $this->mutationGenerator
            ->method('generate')
            ->willReturn([])
        ;

        $this->metricsCalculator
            ->method('getEscapedCount')
            ->willReturn($escapedCount)
        ;

        $this->maxTimeoutsChecker
            ->expects($this->once())
            ->method('checkTimeouts')
        ;

        $this->minMsiChecker
            ->expects($this->once())
            ->method('checkMetrics')
        ;

        $this->createEngine($config)->execute();
    }

    public static function belowMaxEscapedMutantsProvider(): iterable
    {
        yield 'no maximum' => [null, 10];

        yield 'fewer escaped mutants than the maximum' => [2, 1];
    }

    private function createEngine(
        ?Configuration $config = null,
        ?StaticAnalysisTestFramework $staticAnalysisTestFramework = null,
    ): Engine {
        return new Engine(
            config: $config ?? ConfigurationBuilder::withMinimalTestData()
                ->withSkipInitialTests(false)
                ->withUncovered(true)
                ->build(),
            testFramework: $this->testFramework,
            eventDispatcher: $this->eventDispatcher,
            mutationGenerator: $this->mutationGenerator,
            mutationTestingRunner: $this->mutationTestingRunner,
            minMsiChecker: $this->minMsiChecker,
            maxTimeoutsChecker: $this->maxTimeoutsChecker,
            metricsCalculator: $this->metricsCalculator,
            preloadedSourceChecker: $this->preloadedSourceChecker,
            staticAnalysisTestFramework: $staticAnalysisTestFramework ?? new NullStaticAnalysisTestFramework(),
        );
    }
}
