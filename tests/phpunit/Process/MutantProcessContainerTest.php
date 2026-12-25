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

namespace Infection\Tests\Process;

use ArrayObject;
use Infection\Mutant\DetectionStatus;
use Infection\Mutant\EvaluationAttemptResult;
use Infection\Mutant\EvaluationStrategy\Action\Action;
use Infection\Mutant\EvaluationStrategy\Action\FinishEvaluation;
use Infection\Mutant\EvaluationStrategy\Action\RunEvaluation;
use Infection\Mutant\EvaluationStrategy\EvaluationStrategy;
use Infection\Mutant\Mutant;
use Infection\Process\MutantProcess;
use Infection\Process\MutantProcessContainer;
use Infection\TestFramework\Contracts\Mutant\SuspiciousResult;
use Infection\Testing\TestFramework\Debug\FixedMutantProcessDetectionStatusResolver;
use Infection\Tests\Mutant\MutantBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Webmozart\Assert\InvalidArgumentException;

#[CoversClass(MutantProcessContainer::class)]
final class MutantProcessContainerTest extends TestCase
{
    public function test_it_exposes_the_mutant_without_starting_evaluation(): void
    {
        $process = MutantProcessBuilder::withMinimalTestData()->build();
        $mutant = $process->getMutant();

        $container = MutantProcessContainer::from($mutant, static fn (): MutantProcess => $process);

        $this->assertSame($mutant, $container->getMutant());
        $this->assertTrue($container->isCold());
        $this->assertSame($process, $container->getCurrent());
        $this->assertFalse($container->isCold());
    }

    public function test_it_finishes_a_completed_attempt_without_a_follow_up_factory(): void
    {
        $mutant = MutantBuilder::withCompleteTestData()->build();
        $process = self::createCompletedProcess(DetectionStatus::ESCAPED, $mutant);
        $container = MutantProcessContainer::from($mutant, static fn (): MutantProcess => $process);

        $this->assertSame($process, $container->getCurrent());
        $this->assertFalse($container->hasNext());
    }

    #[DataProvider('detectionStatusProvider')]
    public function test_only_escaped_mutants_have_a_follow_up_process(DetectionStatus $status, bool $hasNext): void
    {
        $mutant = MutantBuilder::withCompleteTestData()->build();
        $process = self::createCompletedProcess($status, $mutant);

        $container = MutantProcessContainer::from($mutant, static fn (): MutantProcess => $process)
            ->append(function (): MutantProcess {
                $this->fail('Checking for a follow-up must not create its process.');
            })
        ;

        $this->assertSame($hasNext, $container->hasNext());
    }

    public function test_it_creates_each_process_lazily_once_and_advances_in_order(): void
    {
        $mutant = MutantBuilder::withCompleteTestData()->build();
        $first = self::createCompletedProcess(DetectionStatus::ESCAPED, $mutant);
        $second = self::createCompletedProcess(DetectionStatus::ESCAPED, $mutant);
        $third = self::createCompletedProcess(DetectionStatus::KILLED_BY_STATIC_ANALYSIS, $mutant);

        /** @var ArrayObject<int, string> $calls */
        $calls = new ArrayObject();

        $container = MutantProcessContainer::from(
            $mutant,
            static function () use ($first, $calls): MutantProcess {
                $calls->append('first');

                return $first;
            },
        );
        $appended = $container->append(static function () use ($second, $calls): MutantProcess {
            $calls->append('second');

            return $second;
        });
        $container
            ->append(static function () use ($third, $calls): MutantProcess {
                $calls->append('third');

                return $third;
            })
            ->append(function (): MutantProcess {
                $this->fail('A killed mutant must not advance to the remaining process.');
            })
        ;

        $this->assertSame($container, $appended);
        $this->assertSame([], $calls->getArrayCopy());
        $this->assertSame($first, $container->getCurrent());
        $this->assertSame($first, $container->getCurrent());
        $this->assertTrue($container->hasNext());
        $this->assertSame(['first'], $calls->getArrayCopy());

        $this->assertSame($second, $container->createNext());
        $this->assertSame($second, $container->getCurrent());
        $this->assertTrue($container->hasNext());
        $this->assertSame(['first', 'second'], $calls->getArrayCopy());

        $this->assertSame($third, $container->createNext());
        $this->assertSame($third, $container->getCurrent());
        $this->assertFalse($container->hasNext());
        $this->assertSame(['first', 'second', 'third'], $calls->getArrayCopy());
    }

    #[DataProvider('completedAttemptsProvider')]
    public function test_it_finalizes_with_the_last_status_and_retains_every_attempt(
        DetectionStatus $firstStatus,
        ?DetectionStatus $secondStatus,
        float $scheduledAt = 100.0,
    ): void {
        $mutant = MutantBuilder::withCompleteTestData()->build();
        $first = $this->stubCompletedProcess(
            $firstStatus,
            'phpunit',
            'test output',
            1.25,
            finishedAt: $scheduledAt + 1.25,
        );
        $container = MutantProcessContainer::from($mutant, static fn (): MutantProcess => $first);
        $container->markAsScheduled($scheduledAt);
        $container->getCurrent();
        $expectedHistory = [$first];
        $expectedCommand = 'phpunit';
        $expectedOutput = 'test output';

        if ($secondStatus !== null) {
            $expectedCommand = 'phpstan';
            $expectedOutput = 'analysis output';
            $second = $this->stubCompletedProcess(
                $secondStatus,
                $expectedCommand,
                $expectedOutput,
                0.25,
                finishedAt: $scheduledAt + 5.0,
            );
            $container->append(static fn (): MutantProcess => $second);
            $this->assertTrue($container->hasNext());
            $container->createNext();
            $container->markAsScheduled($scheduledAt + 2.0);
            $expectedHistory[] = $second;
        }

        $expectedStatus = $secondStatus ?? $firstStatus;

        if ($expectedStatus !== DetectionStatus::ESCAPED) {
            $container->append(function (): MutantProcess {
                $this->fail('Finalization must not create unused processes.');
            });
        }

        $actual = $container->getMutantExecutionResult();

        $expectedTimeIncludingQueueTime = $secondStatus === null
            ? 1.25
            : 5.0;
        $this->assertSame($expectedHistory, $actual->getEvaluationHistory());
        $this->assertSame(
            $expectedTimeIncludingQueueTime,
            $actual->getEvaluationTimeIncludingQueueTimeInSeconds(),
        );
        $expectedTimeExcludingQueueTime = $secondStatus === null
            ? 1.25
            : 1.5;
        $this->assertSame(
            $expectedTimeExcludingQueueTime,
            $actual->getEvaluationTimeExcludingQueueTimeInSeconds(),
        );
        $this->assertSame($expectedStatus, $actual->getDetectionStatus());
        $this->assertSame($expectedCommand, $actual->getProcessCommandLine());
        $this->assertSame($expectedOutput, $actual->getProcessOutput());
        $this->assertSame($actual, $container->getMutantExecutionResult());
    }

    public function test_it_cannot_finalize_a_mutant_evaluation_that_was_never_scheduled(): void
    {
        $process = $this->stubCompletedProcess(DetectionStatus::ESCAPED, 'phpunit', '', 0.5);
        $container = MutantProcessContainer::from(
            MutantBuilder::withMinimalTestData()->build(),
            static fn (): MutantProcess => $process,
        );
        $container->getCurrent();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot finalize a mutant evaluation that was never scheduled.');

        $container->getMutantExecutionResult();
    }

    public function test_it_cannot_report_evaluation_time_before_final_completion(): void
    {
        $process = MutantProcessBuilder::withMinimalTestData()->build();
        $container = MutantProcessContainer::from(
            MutantBuilder::withMinimalTestData()->build(),
            static fn (): MutantProcess => $process,
        );
        $container->markAsScheduled(0.0);
        $container->getCurrent();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot resolve the detection status before the mutant process has finished.');

        $container->getMutantExecutionResult();
    }

    public function test_it_cannot_report_before_creating_a_process(): void
    {
        $container = MutantProcessContainer::from(
            MutantBuilder::withMinimalTestData()->build(),
            function (): MutantProcess {
                $this->fail('Reporting must not create a process.');
            },
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot finalize a mutant before evaluation has started.');

        $container->getMutantExecutionResult();
    }

    public function test_it_cannot_report_an_unfinished_process(): void
    {
        $mutant = MutantBuilder::withMinimalTestData()->build();
        $process = new MutantProcess(
            new Process(['phpunit']),
            $mutant,
            'PHPUnit',
            new FixedMutantProcessDetectionStatusResolver(DetectionStatus::ESCAPED),
            includeErrorOutput: false,
        );
        $container = MutantProcessContainer::from($mutant, static fn (): MutantProcess => $process);
        $container->getCurrent();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot resolve the detection status before the mutant process has finished.');

        $container->getMutantExecutionResult();
    }

    public function test_it_cannot_finalize_while_a_follow_up_is_pending(): void
    {
        $process = $this->createStub(MutantProcess::class);
        $process->method('getResult')->willReturn(DetectionStatus::ESCAPED);
        $container = MutantProcessContainer::from(MutantBuilder::withCompleteTestData()->build(), static fn (): MutantProcess => $process);
        $container->getCurrent();
        $container->append(function (): MutantProcess {
            $this->fail('Checking completion must not create the pending process.');
        });

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot finalize a mutant while another evaluation attempt is pending.');

        $container->getMutantExecutionResult();
    }

    public function test_it_cannot_append_an_evaluation_after_returning_the_result(): void
    {
        $mutant = MutantBuilder::withCompleteTestData()->build();
        $process = self::createCompletedProcess(DetectionStatus::ESCAPED, $mutant);

        $container = MutantProcessContainer::from($mutant, static fn (): MutantProcess => $process);
        $container->markAsScheduled(0.0);
        $container->getCurrent();
        $container->getMutantExecutionResult();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot change the evaluation after retrieving the final mutant result.');

        $container->append(static fn (): MutantProcess => $process);
    }

    public function test_it_cannot_advance_after_returning_the_result(): void
    {
        $mutant = MutantBuilder::withCompleteTestData()->build();
        $process = self::createCompletedProcess(DetectionStatus::ESCAPED, $mutant);

        $container = MutantProcessContainer::from($mutant, static fn (): MutantProcess => $process);
        $container->markAsScheduled(0.0);
        $container->getCurrent();
        $container->getMutantExecutionResult();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot change the evaluation after retrieving the final mutant result.');

        $container->createNext();
    }

    public static function completedAttemptsProvider(): iterable
    {
        yield 'tests escape then analysis detects' => [DetectionStatus::ESCAPED, DetectionStatus::KILLED_BY_STATIC_ANALYSIS];

        yield 'both evaluators escape' => [DetectionStatus::ESCAPED, DetectionStatus::ESCAPED];

        yield 'analysis errors' => [DetectionStatus::ESCAPED, DetectionStatus::ERROR];

        yield 'analysis times out' => [DetectionStatus::ESCAPED, DetectionStatus::TIMED_OUT];

        yield 'single escaped stage' => [DetectionStatus::ESCAPED, null];

        yield 'tests kill' => [DetectionStatus::KILLED_BY_TESTS, null];

        yield 'tests error' => [DetectionStatus::ERROR, null];

        yield 'tests time out' => [DetectionStatus::TIMED_OUT, null];

        yield 'scheduling at timestamp zero' => [DetectionStatus::ESCAPED, DetectionStatus::KILLED_BY_STATIC_ANALYSIS, 0.0];
    }

    public static function detectionStatusProvider(): iterable
    {
        yield 'escaped' => [DetectionStatus::ESCAPED, true];

        yield 'killed by tests' => [DetectionStatus::KILLED_BY_TESTS, false];

        yield 'killed by static analysis' => [DetectionStatus::KILLED_BY_STATIC_ANALYSIS, false];

        yield 'error' => [DetectionStatus::ERROR, false];

        yield 'timeout' => [DetectionStatus::TIMED_OUT, false];

        yield 'syntax error' => [DetectionStatus::SYNTAX_ERROR, false];

        yield 'skipped' => [DetectionStatus::SKIPPED, false];

        yield 'not covered' => [DetectionStatus::NOT_COVERED, false];

        yield 'ignored' => [DetectionStatus::IGNORED, false];
    }

    public function test_it_stops_after_a_nested_follow_up_detects_the_mutant(): void
    {
        $mutant = MutantBuilder::withCompleteTestData()->build();
        $outerProcess = $this->stubCompletedProcess(DetectionStatus::ESCAPED, 'outer-evaluator', 'outer output', 0.5);
        $first = $this->stubCompletedProcess(DetectionStatus::ESCAPED, 'phpunit', 'test output', 1.25);
        $last = $this->stubCompletedProcess(DetectionStatus::KILLED_BY_STATIC_ANALYSIS, 'phpstan', 'analysis output', 0.25);
        $child = MutantProcessContainer::from($mutant, static fn (): MutantProcess => $first)
            ->append(static fn (): MutantProcess => $last)
        ;
        $container = MutantProcessContainer::from($mutant, static fn (): MutantProcess => $outerProcess)
            ->append(static fn (): MutantProcessContainer => $child)
            ->append(function (): MutantProcess {
                $this->fail('A nested follow-up detected the mutant, so the outer follow-up must stay unused.');
            })
        ;
        $container->markAsScheduled(0.0);

        $this->assertSame($outerProcess, $container->getCurrent());
        $this->assertTrue($container->hasNext());
        $this->assertSame($first, $container->createNext());
        $this->assertTrue($container->hasNext());
        $this->assertSame($last, $container->createNext());
        $this->assertFalse($container->hasNext());
        $result = $container->getMutantExecutionResult();

        $this->assertSame([$outerProcess, $first, $last], $result->getEvaluationHistory());
        $this->assertSame(DetectionStatus::KILLED_BY_STATIC_ANALYSIS, $result->getDetectionStatus());
    }

    public function test_it_finishes_nested_follow_ups_without_another_outer_evaluator(): void
    {
        $mutant = MutantBuilder::withCompleteTestData()->build();
        $first = $this->stubCompletedProcess(DetectionStatus::ESCAPED, 'phpunit', 'test output', 1.25);
        $last = $this->stubCompletedProcess(DetectionStatus::KILLED_BY_STATIC_ANALYSIS, 'phpstan', 'analysis output', 0.25);
        $child = MutantProcessContainer::from($mutant, static fn (): MutantProcess => $first)
            ->append(static fn (): MutantProcess => $last)
        ;
        $container = MutantProcessContainer::from($mutant, static fn (): MutantProcessContainer => $child);
        $container->markAsScheduled(0.0);

        $this->assertSame($first, $container->getCurrent());
        $this->assertTrue($container->hasNext());
        $this->assertSame($last, $container->createNext());
        $this->assertFalse($container->hasNext());
        $this->assertSame([$first, $last], $container->getMutantExecutionResult()->getEvaluationHistory());
    }

    public function test_it_changes_strategy_on_a_cold_copy(): void
    {
        $mutant = MutantBuilder::withCompleteTestData()->build();
        $attempt = new EvaluationAttemptResult('Evaluator', DetectionStatus::ESCAPED);
        $original = MutantProcessContainer::from($mutant, static fn (): EvaluationAttemptResult => $attempt);
        $strategy = $this->createStub(EvaluationStrategy::class);
        $strategy->method('decide')->willReturn(new FinishEvaluation(DetectionStatus::ERROR));

        $original->markAsScheduled(1.0);
        $copy = $original->withStrategy($strategy);

        $this->assertTrue($original->isCold());
        $this->assertTrue($copy->isCold());
        $this->assertSame($attempt, $copy->getCurrent());
        $this->assertFalse($copy->isCold());
        $this->assertSame($attempt, $original->getCurrent());
        $this->assertSame(DetectionStatus::ESCAPED, $original->getMutantExecutionResult()->getDetectionStatus());
        $this->assertSame(DetectionStatus::ERROR, $copy->getMutantExecutionResult()->getDetectionStatus());
    }

    public function test_a_strategy_cannot_request_an_evaluation_after_the_sequence_ends(): void
    {
        $mutant = MutantBuilder::withCompleteTestData()->build();
        $attempt = new EvaluationAttemptResult('Evaluator', DetectionStatus::ESCAPED);
        $strategy = $this->createMock(EvaluationStrategy::class);
        $strategy
            ->expects($this->once())
            ->method('decide')
            ->with([$attempt], false)
            ->willReturn(new RunEvaluation())
        ;
        $container = MutantProcessContainer::from($mutant, static fn (): EvaluationAttemptResult => $attempt)
            ->withStrategy($strategy)
        ;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The strategy requested another evaluation after the configured sequence ended.');

        $container->hasNext();
    }

    public function test_it_rejects_an_action_without_a_handler(): void
    {
        $mutant = MutantBuilder::withCompleteTestData()->build();
        $attempt = new EvaluationAttemptResult('Evaluator', DetectionStatus::ESCAPED);
        $strategy = $this->createStub(EvaluationStrategy::class);
        $strategy->method('decide')->willReturn($this->createStub(Action::class));
        $container = MutantProcessContainer::from($mutant, static fn (): EvaluationAttemptResult => $attempt)
            ->withStrategy($strategy)
        ;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The evaluation strategy returned an unsupported action.');

        $container->hasNext();
    }

    public function test_the_strategy_can_finalize_without_running_the_remaining_evaluator(): void
    {
        $mutant = MutantBuilder::withCompleteTestData()->build();
        $attempt = new EvaluationAttemptResult('Evaluator', DetectionStatus::ESCAPED);
        $unused = function (): EvaluationAttemptResult {
            $this->fail('The strategy has decided that no further evaluation is needed.');
        };
        $strategy = $this->createMock(EvaluationStrategy::class);
        $strategy
            ->expects($this->once())
            ->method('decide')
            ->with([$attempt], true)
            ->willReturn(new FinishEvaluation(DetectionStatus::KILLED_BY_TESTS))
        ;
        $evaluation = MutantProcessContainer::from($mutant, static fn (): EvaluationAttemptResult => $attempt)
            ->append($unused)
            ->withStrategy($strategy)
        ;

        $this->assertFalse($evaluation->hasNext());
        $this->assertFalse($evaluation->hasNext());
        $evaluation->getCurrent();
        $evaluation->markAsScheduled(1.0);
        $final = $evaluation->getMutantExecutionResult();

        $this->assertSame(DetectionStatus::KILLED_BY_TESTS, $final->getDetectionStatus());
        $this->assertSame([$attempt], $final->getEvaluationHistory());
        $this->assertSame($final, $evaluation->getMutantExecutionResult());
    }

    public function test_it_records_a_suspicious_process_as_an_error(): void
    {
        $mutant = MutantBuilder::withCompleteTestData()->build();
        $process = $this->createStub(MutantProcess::class);
        $process->method('getFinishedAt')->willReturn(2.0);
        $suspicious = new SuspiciousResult();
        $process->method('getResult')->willReturn($suspicious);
        $container = MutantProcessContainer::from($mutant, static fn (): MutantProcess => $process);
        $process->method('getProcess')->willReturn($this->createStub(Process::class));
        $container->markAsScheduled(1.0);
        $container->getCurrent();

        $result = $container->getMutantExecutionResult();

        $this->assertSame(DetectionStatus::ERROR, $result->getDetectionStatus());
        $this->assertSame([$suspicious], $result->getEvaluationObservations());
    }

    private function stubCompletedProcess(
        DetectionStatus $status,
        string $command,
        string $output,
        float $wallTimeInSeconds,
        float $finishedAt = 1.0,
    ): MutantProcess {
        $process = $this->createStub(Process::class);
        $process->method('getCommandLine')->willReturn($command);
        $attempt = $this->createStub(MutantProcess::class);
        $attempt->method('getProcess')->willReturn($process);
        $attempt->method('getResult')->willReturn($status);
        $attempt->method('getResultOutput')->willReturn($output);
        $attempt->method('getWallTimeInSeconds')->willReturn($wallTimeInSeconds);
        $attempt->method('getFinishedAt')->willReturn($finishedAt);

        return $attempt;
    }

    private static function createCompletedProcess(DetectionStatus $status, Mutant $mutant): MutantProcess
    {
        $resolver = new FixedMutantProcessDetectionStatusResolver($status);
        $process = MutantProcessBuilder::withMinimalTestData()
            ->withMutant($mutant)
            ->withDetectionStatusResolver($resolver)
            ->build()
        ;
        $process->getProcess()->start();
        $process->markAsFinished(1.0);

        return $process;
    }
}
