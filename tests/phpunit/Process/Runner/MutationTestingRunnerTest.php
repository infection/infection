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

namespace Infection\Tests\Process\Runner;

use function array_filter;
use function array_map;
use function array_values;
use ArrayIterator;
use function count;
use DuoClock\TimeSpy;
use function implode;
use Infection\AbstractTestFramework\Coverage\TestLocation;
use Infection\Differ\DiffSourceCodeMatcher;
use Infection\Event\Events\MutationAnalysis\MutationEvaluation\MutantProcessWasFinished;
use Infection\Event\Events\MutationAnalysis\MutationEvaluation\MutationEvaluationWasStarted;
use Infection\Event\Events\MutationAnalysis\MutationTestingWasFinished;
use Infection\Event\Events\MutationAnalysis\MutationTestingWasStarted;
use Infection\Mutant\DetectionStatus;
use Infection\Mutant\EvaluationAttemptResult;
use Infection\Mutant\EvaluationStrategy\Action\FinishEvaluation;
use Infection\Mutant\EvaluationStrategy\Action\RunEvaluation;
use Infection\Mutant\EvaluationStrategy\EvaluationStrategy;
use Infection\Mutant\EvaluationStrategy\SequentialEvaluationStrategy;
use Infection\Mutant\Mutant;
use Infection\Mutant\MutantExecutionResult;
use Infection\Mutant\MutantFactory;
use Infection\Mutation\Mutation;
use Infection\Mutator\Loop\For_;
use Infection\PhpParser\MutatedNode;
use Infection\Process\DryRunProcess;
use Infection\Process\MutantProcess;
use Infection\Process\MutantProcessContainer;
use Infection\Process\Runner\MutationTestingRunner;
use Infection\Process\Runner\ParallelProcessRunner;
use Infection\Process\Runner\ProcessQueue;
use Infection\Process\Runner\ProcessRunner;
use Infection\TestFramework\CombinedTestFramework;
use Infection\TestFramework\Contracts\TestFramework;
use Infection\Testing\MutatorName;
use Infection\Testing\TestFramework\Debug\FixedMutantProcessDetectionStatusResolver;
use Infection\Tests\Fixtures\Event\EventDispatcherCollector;
use Infection\Tests\Mutant\MutantBuilder;
use Infection\Tests\Mutant\MutantExecutionResultBuilder;
use Infection\Tests\WithConsecutive;
use Override;
use PhpParser\Node;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Constraint\Callback;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use function sprintf;
use Symfony\Component\Filesystem\Filesystem;

#[AllowMockObjectsWithoutExpectations]
#[CoversClass(MutationTestingRunner::class)]
final class MutationTestingRunnerTest extends TestCase
{
    private const float TIMEOUT = 100.0;

    private MockObject&TestFramework $testFrameworkMock;

    private MockObject&MutantFactory $mutantFactoryMock;

    private MockObject&ProcessRunner $processRunnerMock;

    private EventDispatcherCollector $eventDispatcher;

    private MockObject&Filesystem $fileSystemMock;

    private MockObject&DiffSourceCodeMatcher $diffSourceCodeMatcher;

    private MutationTestingRunner $runner;

    #[Override]
    protected function setUp(): void
    {
        $this->testFrameworkMock = $this->createMock(TestFramework::class);
        $this->mutantFactoryMock = $this->createMock(MutantFactory::class);
        $this->processRunnerMock = $this->createMock(ProcessRunner::class);
        $this->eventDispatcher = new EventDispatcherCollector();
        $this->fileSystemMock = $this->createMock(Filesystem::class);
        $this->diffSourceCodeMatcher = $this->createMock(DiffSourceCodeMatcher::class);

        $this->runner = new MutationTestingRunner(
            $this->testFrameworkMock,
            $this->mutantFactoryMock,
            $this->processRunnerMock,
            $this->eventDispatcher,
            $this->fileSystemMock,
            $this->diffSourceCodeMatcher,
            false,
            self::TIMEOUT,
            [],
        );
    }

    public function test_it_does_not_create_processes_when_there_is_not_mutations(): void
    {
        $mutations = [];
        $this->processRunnerMock
            ->expects($this->once())
            ->method('run')
            ->with($this->emptyIterable())
        ;

        $this->runner->run($mutations);

        $this->assertAreSameEvents(
            [
                new MutationTestingWasStarted(0, $this->processRunnerMock),
                new MutationTestingWasFinished(),
            ],
            $this->eventDispatcher->getEvents(),
        );
    }

    public function test_it_applies_and_run_the_mutations(): void
    {
        $mutations = [
            $mutation0 = $this->createMutation(0),
            $mutation1 = $this->createMutation(1, self::TIMEOUT - 1.0),
            $mutation2 = $this->createMutation(2, self::TIMEOUT),
            $mutation3 = $this->createMutation(3, coveredByTests: false),
        ];
        $this->mutantFactoryMock
            ->method('create')
            ->with(...WithConsecutive::create(
                [$mutation0],
                [$mutation1],
                [$mutation2],
                [$mutation3],
            ))
            ->willReturnOnConsecutiveCalls(
                $mutant0 = MutantBuilder::withMinimalTestData()
                    ->withMutantFilePath('/path/to/mutant0')
                    ->withMutation($mutation0)
                    ->withMutatedCode('mutated code 0')
                    ->build(),
                $mutant1 = MutantBuilder::withMinimalTestData()
                    ->withMutantFilePath('/path/to/mutant1')
                    ->withMutation($mutation1)
                    ->withMutatedCode('mutated code 1')
                    ->build(),
                MutantBuilder::withMinimalTestData()
                    ->withMutation($mutation2)
                    ->build(),
                MutantBuilder::withMinimalTestData()
                    ->withMutation($mutation3)
                    ->build(),
            )
        ;

        $this->fileSystemMock
            ->expects($this->exactly(2))
            ->method('dumpFile')
            ->with(...WithConsecutive::create(
                ['/path/to/mutant0', 'mutated code 0'],
                ['/path/to/mutant1', 'mutated code 1'],
            ))
        ;

        $this->testFrameworkMock
            ->method('test')
            ->with(...WithConsecutive::create(
                [$mutant0],
                [$mutant1],
            ))
            ->willReturnOnConsecutiveCalls(
                $process0 = $this->buildCoveredMutantProcessContainer(),
                $process1 = $this->buildCoveredMutantProcessContainer(),
            )
        ;

        $this->processRunnerMock
            ->expects($this->once())
            ->method('run')
            ->with($this->iterableContaining([$process0, $process1]))
        ;

        $this->runner->run($mutations);

        $this->assertAreSameEvents(
            [
                new MutationTestingWasStarted(4, $this->processRunnerMock),
                new MutationEvaluationWasStarted($mutation0),
                new MutationEvaluationWasStarted($mutation1),
                new MutationEvaluationWasStarted($mutation2),
                new MutantProcessWasFinished(
                    MutantExecutionResultBuilder::withMinimalTestData()->build(),
                ),
                new MutationEvaluationWasStarted($mutation3),
                new MutantProcessWasFinished(
                    MutantExecutionResultBuilder::withMinimalTestData()->build(),
                ),
                new MutationTestingWasFinished(),
            ],
            $this->eventDispatcher->getEvents(),
        );

        /** @var MutantProcessWasFinished $secondSkippedEvent */
        $secondSkippedEvent = $this->eventDispatcher->getEvents()[6];

        $this->assertSame(
            DetectionStatus::NOT_COVERED,
            $secondSkippedEvent->executionResult->getDetectionStatus(),
            'Mutations should be processed in the order they are given',
        );
    }

    public function test_it_skips_only_the_mutations_for_which_every_test_is_over_the_timeout(): void
    {
        $mutations = [
            $mutation0 = $this->createMutation(0, [self::TIMEOUT - 1.0, self::TIMEOUT - 1.0]),
            $mutation1 = $this->createMutation(1, [self::TIMEOUT + 1.0, self::TIMEOUT - 1.0]),
            $mutation2 = $this->createMutation(2, [self::TIMEOUT, self::TIMEOUT + 1.0]),
        ];
        $this->mutantFactoryMock
            ->method('create')
            ->with(...WithConsecutive::create(
                [$mutation0],
                [$mutation1],
                [$mutation2],
            ))
            ->willReturnOnConsecutiveCalls(
                $mutant0 = MutantBuilder::withMinimalTestData()
                    ->withMutantFilePath('/path/to/mutant0')
                    ->withMutation($mutation0)
                    ->withMutatedCode('mutated code 0')
                    ->build(),
                $mutant1 = MutantBuilder::withMinimalTestData()
                    ->withMutantFilePath('/path/to/mutant1')
                    ->withMutation($mutation1)
                    ->withMutatedCode('mutated code 1')
                    ->build(),
                MutantBuilder::withMinimalTestData()
                    ->withMutation($mutation2)
                    ->build(),
            )
        ;

        $this->fileSystemMock
            ->expects($this->exactly(2))
            ->method('dumpFile')
            ->with(...WithConsecutive::create(
                ['/path/to/mutant0', 'mutated code 0'],
                ['/path/to/mutant1', 'mutated code 1'],
            ))
        ;

        $this->testFrameworkMock
            ->method('test')
            ->with(...WithConsecutive::create(
                [$mutant0],
                [$mutant1],
            ))
            ->willReturnOnConsecutiveCalls(
                $process0 = $this->buildCoveredMutantProcessContainer(),
                $process1 = $this->buildCoveredMutantProcessContainer(),
            )
        ;

        $this->processRunnerMock
            ->expects($this->once())
            ->method('run')
            ->with($this->iterableContaining([$process0, $process1]))
        ;

        $this->runner->run($mutations);

        $this->assertAreSameEvents(
            [
                new MutationTestingWasStarted(3, $this->processRunnerMock),
                new MutationEvaluationWasStarted($mutation0),
                new MutationEvaluationWasStarted($mutation1),
                new MutationEvaluationWasStarted($mutation2),
                new MutantProcessWasFinished(
                    MutantExecutionResultBuilder::withMinimalTestData()->build(),
                ),
                new MutationTestingWasFinished(),
            ],
            $this->eventDispatcher->getEvents(),
        );

        /** @var MutantProcessWasFinished $skippedEvent */
        $skippedEvent = $this->eventDispatcher->getEvents()[4];

        $this->assertSame(
            DetectionStatus::SKIPPED,
            $skippedEvent->executionResult->getDetectionStatus(),
        );
    }

    public function test_it_applies_and_run_only_matched_by_id_mutants(): void
    {
        $mutations = [
            $mutation0 = $this->createMutation(0),
            $this->createMutation(1, self::TIMEOUT - 1.0),
            $this->createMutation(2, self::TIMEOUT),
            $this->createMutation(3, coveredByTests: false),
        ];
        $this->mutantFactoryMock
            ->method('create')
            ->with(...WithConsecutive::create(
                [$mutation0],
            ))
            ->willReturn(
                $mutant0 = MutantBuilder::withMinimalTestData()
                    ->withMutantFilePath('/path/to/mutant0')
                    ->withMutation($mutation0)
                    ->withMutatedCode('mutated code 0')
                    ->build(),
            )
        ;

        $this->fileSystemMock
            ->expects($this->exactly(1))
            ->method('dumpFile')
            ->with(...WithConsecutive::create(
                ['/path/to/mutant0', 'mutated code 0'],
            ))
        ;

        $this->testFrameworkMock
            ->method('test')
            ->with(...WithConsecutive::create(
                [$mutant0],
            ))
            ->willReturn(
                $process0 = $this->buildCoveredMutantProcessContainer(),
            )
        ;

        $this->processRunnerMock
            ->expects($this->once())
            ->method('run')
            ->with($this->iterableContaining([$process0]))
            ->willReturn([$process0])
        ;

        $this->runner = new MutationTestingRunner(
            $this->testFrameworkMock,
            $this->mutantFactoryMock,
            $this->processRunnerMock,
            $this->eventDispatcher,
            $this->fileSystemMock,
            $this->diffSourceCodeMatcher,
            false,
            self::TIMEOUT,
            [],
            ['fd952823181329ed33260b45eb3aa956'], // mutation with index 0
        );

        $this->runner->run($mutations);

        $this->assertAreSameEvents(
            [
                new MutationTestingWasStarted(4, $this->processRunnerMock),
                new MutationEvaluationWasStarted($mutation0),
                new MutantProcessWasFinished(
                    MutantExecutionResultBuilder::withMinimalTestData()->build(),
                ),
                new MutationTestingWasFinished(),
            ],
            $this->eventDispatcher->getEvents(),
        );
    }

    public function test_it_applies_and_run_all_mutations_matched_by_any_of_the_ids(): void
    {
        $mutations = [
            $mutation0 = $this->createMutation(0),
            $this->createMutation(1),
            $mutation2 = $this->createMutation(2),
        ];

        $this->mutantFactoryMock
            ->method('create')
            ->with(...WithConsecutive::create(
                [$mutation0],
                [$mutation2],
            ))
            ->willReturnOnConsecutiveCalls(
                $mutant0 = MutantBuilder::withMinimalTestData()
                    ->withMutantFilePath('/path/to/mutant0')
                    ->withMutation($mutation0)
                    ->withMutatedCode('mutated code 0')
                    ->build(),
                $mutant2 = MutantBuilder::withMinimalTestData()
                    ->withMutantFilePath('/path/to/mutant2')
                    ->withMutation($mutation2)
                    ->withMutatedCode('mutated code 2')
                    ->build(),
            )
        ;

        $this->fileSystemMock
            ->expects($this->exactly(2))
            ->method('dumpFile')
            ->with(...WithConsecutive::create(
                ['/path/to/mutant0', 'mutated code 0'],
                ['/path/to/mutant2', 'mutated code 2'],
            ))
        ;

        $this->testFrameworkMock
            ->method('test')
            ->with(...WithConsecutive::create(
                [$mutant0],
                [$mutant2],
            ))
            ->willReturnOnConsecutiveCalls(
                $process0 = $this->buildCoveredMutantProcessContainer(),
                $process2 = $this->buildCoveredMutantProcessContainer(),
            )
        ;

        $this->processRunnerMock
            ->expects($this->once())
            ->method('run')
            ->with($this->iterableContaining([$process0, $process2]))
            ->willReturn([$process0, $process2])
        ;

        /** @var list<non-empty-string> $mutantIds */
        $mutantIds = [$mutation0->getHash(), $mutation2->getHash(), 'unknown-hash'];

        $this->runner = new MutationTestingRunner(
            $this->testFrameworkMock,
            $this->mutantFactoryMock,
            $this->processRunnerMock,
            $this->eventDispatcher,
            $this->fileSystemMock,
            $this->diffSourceCodeMatcher,
            false,
            self::TIMEOUT,
            [],
            $mutantIds,
        );

        $this->runner->run($mutations);

        $this->assertAreSameEvents(
            [
                new MutationTestingWasStarted(3, $this->processRunnerMock),
                new MutationEvaluationWasStarted($mutation0),
                new MutationEvaluationWasStarted($mutation2),
                new MutantProcessWasFinished(
                    MutantExecutionResultBuilder::withMinimalTestData()->build(),
                ),
                new MutantProcessWasFinished(
                    MutantExecutionResultBuilder::withMinimalTestData()->build(),
                ),
                new MutationTestingWasFinished(),
            ],
            $this->eventDispatcher->getEvents(),
        );
    }

    public function test_it_applies_and_run_the_mutations_when_concurrent_execution_requested(): void
    {
        $mutations = new ArrayIterator([
            $mutation0 = $this->createMutation(0),
            $mutation1 = $this->createMutation(1),
        ]);

        $this->mutantFactoryMock
            ->method('create')
            ->with(...WithConsecutive::create(
                [$mutation0],
                [$mutation1],
            ))
            ->willReturnOnConsecutiveCalls(
                $mutant0 = MutantBuilder::withMinimalTestData()
                    ->withMutantFilePath('/path/to/mutant0')
                    ->withMutation($mutation0)
                    ->withMutatedCode('mutated code 0')
                    ->build(),
                $mutant1 = MutantBuilder::withMinimalTestData()
                    ->withMutantFilePath('/path/to/mutant1')
                    ->withMutation($mutation1)
                    ->withMutatedCode('mutated code 1')
                    ->build(),
            )
        ;

        $this->fileSystemMock
            ->expects($this->exactly(2))
            ->method('dumpFile')
            ->with(...WithConsecutive::create(
                ['/path/to/mutant0', 'mutated code 0'],
                ['/path/to/mutant1', 'mutated code 1'],
            ))
        ;

        $this->testFrameworkMock
            ->method('test')
            ->with(...WithConsecutive::create(
                [$mutant0],
                [$mutant1],
            ))
            ->willReturnOnConsecutiveCalls(
                $process0 = $this->buildCoveredMutantProcessContainer(),
                $process1 = $this->buildCoveredMutantProcessContainer(),
            )
        ;

        $this->processRunnerMock
            ->expects($this->once())
            ->method('run')
            ->with($this->iterableContaining([$process0, $process1]))
        ;

        $this->runner = new MutationTestingRunner(
            $this->testFrameworkMock,
            $this->mutantFactoryMock,
            $this->processRunnerMock,
            $this->eventDispatcher,
            $this->fileSystemMock,
            new DiffSourceCodeMatcher(),
            true,
            100.0,
            [],
        );

        $this->runner->run($mutations);

        $this->assertAreSameEvents(
            [
                new MutationTestingWasStarted(0, $this->processRunnerMock),
                new MutationEvaluationWasStarted($mutation0),
                new MutationEvaluationWasStarted($mutation1),
                new MutationTestingWasFinished(),
            ],
            $this->eventDispatcher->getEvents(),
        );
    }

    public function test_it_does_not_create_processes_when_code_is_ignored_by_regex(): void
    {
        $mutations = new ArrayIterator([
            $mutation0 = $this->createMutation(0),
        ]);

        $mutant = MutantBuilder::withMinimalTestData()
            ->withMutantFilePath('/path/to/mutant0')
            ->withMutation($mutation0)
            ->withMutatedCode('mutated code 0')
            ->withDiff('- Assert::integer(1)')
            ->build()
        ;

        $this->mutantFactoryMock
            ->method('create')
            ->with(...WithConsecutive::create(
                [$mutation0],
            ))
            ->willReturn($mutant)
        ;

        $this->fileSystemMock
            ->expects($this->never())
            ->method($this->anything())
        ;

        $this->testFrameworkMock
            ->expects($this->never())
            ->method($this->anything())
        ;

        $this->processRunnerMock
            ->expects($this->once())
            ->method('run')
            ->with($this->emptyIterable())
        ;

        $this->runner = new MutationTestingRunner(
            $this->testFrameworkMock,
            $this->mutantFactoryMock,
            $this->processRunnerMock,
            $this->eventDispatcher,
            $this->fileSystemMock,
            new DiffSourceCodeMatcher(),
            true,
            100.0,
            [
                'For_' => ['Assert::.*'],
            ],
        );

        $this->runner->run($mutations);

        $this->assertAreSameEvents(
            [
                new MutationTestingWasStarted(0, $this->processRunnerMock),
                new MutationEvaluationWasStarted($mutation0),
                new MutantProcessWasFinished(MutantExecutionResult::createFromNonCoveredMutant($mutant)),
                new MutationTestingWasFinished(),
            ],
            $this->eventDispatcher->getEvents(),
        );
    }

    public function test_it_does_not_create_processes_when_mutants_are_not_matched_by_mutant_id(): void
    {
        $mutations = new ArrayIterator([
            $mutation0 = $this->createMutation(0),
        ]);

        $mutant = MutantBuilder::withMinimalTestData()
            ->withMutantFilePath('/path/to/mutant0')
            ->withMutation($mutation0)
            ->withMutatedCode('mutated code 0')
            ->withDiff('- Assert::integer(1)')
            ->build()
        ;

        $this->mutantFactoryMock
            ->method('create')
            ->with(...WithConsecutive::create(
                [$mutation0],
            ))
            ->willReturn($mutant)
        ;

        $this->fileSystemMock
            ->expects($this->never())
            ->method($this->anything())
        ;

        $this->testFrameworkMock
            ->expects($this->never())
            ->method($this->anything())
        ;

        $this->processRunnerMock
            ->expects($this->once())
            ->method('run')
            ->with($this->emptyIterable())
        ;

        $this->runner = new MutationTestingRunner(
            $this->testFrameworkMock,
            $this->mutantFactoryMock,
            $this->processRunnerMock,
            $this->eventDispatcher,
            $this->fileSystemMock,
            new DiffSourceCodeMatcher(),
            true,
            100.0,
            [
                'For_' => ['Assert::.*'],
            ],
            ['mutant-id-1'],
        );

        $this->runner->run($mutations);

        $this->assertAreSameEvents(
            [
                new MutationTestingWasStarted(0, $this->processRunnerMock),
                new MutationTestingWasFinished(),
            ],
            $this->eventDispatcher->getEvents(),
        );
    }

    public function test_it_keeps_mutations_if_diff_matcher_does_not_match(): void
    {
        $this->diffSourceCodeMatcher
            ->expects($this->once())
            ->method('matches')
            ->willReturn(false)
        ;

        $this->runner = new MutationTestingRunner(
            $this->testFrameworkMock,
            $this->mutantFactoryMock,
            $this->processRunnerMock,
            $this->eventDispatcher,
            $this->fileSystemMock,
            $this->diffSourceCodeMatcher,
            true,
            100.0,
            [
                'For_' => ['Assert::.*'],
            ],
        );

        $mutation = $this->createMutation(0);

        $mutant = MutantBuilder::withMinimalTestData()
            ->withMutation($mutation)
            ->withMutatedCode('mutated code 0')
            ->build()
        ;

        $result = $this->invokeMethod('ignoredByRegex', $mutant);

        $this->assertTrue($result);
        $this->assertCount(0, $this->eventDispatcher->getEvents());
    }

    public function test_it_passes_through_iterables_when_concurrent_execution_requested(): void
    {
        $mutations = new ArrayIterator();

        $this->mutantFactoryMock
            ->expects($this->never())
            ->method($this->anything())
        ;

        $this->testFrameworkMock
            ->expects($this->never())
            ->method($this->anything())
        ;

        $this->processRunnerMock
            ->expects($this->once())
            ->method('run')
            ->with($this->someIterable())
        ;

        $this->runner = new MutationTestingRunner(
            $this->testFrameworkMock,
            $this->mutantFactoryMock,
            $this->processRunnerMock,
            $this->eventDispatcher,
            $this->fileSystemMock,
            new DiffSourceCodeMatcher(),
            true,
            100.0,
            [],
        );

        $this->runner->run($mutations);
    }

    public function test_it_dispatches_events_even_when_no_mutations_is_given(): void
    {
        $mutations = [];
        $this->testFrameworkMock
            ->expects($this->never())
            ->method($this->anything())
        ;

        $this->mutantFactoryMock
            ->expects($this->never())
            ->method($this->anything())
        ;

        $this->processRunnerMock
            ->expects($this->once())
            ->method('run')
            ->with($this->emptyIterable())
        ;

        $this->runner->run($mutations);

        $this->assertAreSameEvents(
            [
                new MutationTestingWasStarted(0, $this->processRunnerMock),
                new MutationTestingWasFinished(),
            ],
            $this->eventDispatcher->getEvents(),
        );
    }

    public function test_it_emits_mutant_process_finished_for_uncovered_mutations(): void
    {
        $mutation = $this->createMutation(0, coveredByTests: false);

        $mutant = MutantBuilder::withMinimalTestData()->withMutation($mutation)->build();

        $result = $this->invokeMethod('uncoveredByTest', $mutant);

        $this->assertFalse($result);
        $this->assertHasEvent(MutantProcessWasFinished::class, $this->eventDispatcher->getEvents());
    }

    public function test_container_to_finished_event(): void
    {
        $history = [$this->createStub(MutantProcess::class)];
        $result = MutantExecutionResultBuilder::withMinimalTestData()
            ->withDetectionStatus(DetectionStatus::KILLED_BY_STATIC_ANALYSIS)
            ->withEvaluationHistory($history)
            ->build()
        ;
        $container = $this->createMock(MutantProcessContainer::class);
        $container
            ->expects($this->once())
            ->method('getMutantExecutionResult')
            ->willReturn($result)
        ;
        $container->expects($this->never())->method('getCurrent');

        $event = $this->invokeMethod('containerToFinishedEvent', $container);

        $this->assertInstanceOf(MutantProcessWasFinished::class, $event);
        $this->assertSame($result, $event->executionResult);
        $this->assertSame($history, $event->executionResult->getEvaluationHistory());
    }

    public function test_it_emits_one_final_event_after_all_evaluators_finish(): void
    {
        $mutation = $this->createMutation(0);

        $mutant = MutantBuilder::withCompleteTestData()
            ->withMutation($mutation)
            ->build()
        ;

        $firstMutantProcess = $this->createDryRunMutantProcess($mutant, 'PHPUnit', DetectionStatus::ESCAPED);
        $lastMutantProcess = $this->createDryRunMutantProcess($mutant, 'PHPStan', DetectionStatus::ERROR);

        $this->mutantFactoryMock
            ->method('create')
            ->willReturn($mutant)
        ;

        $assertNoFinalEvent = function (): void {
            $finished = array_filter(
                $this->eventDispatcher->getEvents(),
                static fn (object $event): bool => $event instanceof MutantProcessWasFinished,
            );
            $this->assertSame([], $finished);
        };

        $this->testFrameworkMock
            ->expects($this->once())
            ->method('test')
            ->willReturnCallback(
                static function () use ($assertNoFinalEvent, $mutant, $firstMutantProcess): MutantProcessContainer {
                    $assertNoFinalEvent();

                    return MutantProcessContainer::from($mutant, static fn (): MutantProcess => $firstMutantProcess);
                },
            )
        ;

        $analysis = $this->createMock(TestFramework::class);
        $analysis
            ->expects($this->once())
            ->method('test')->willReturnCallback(
                static function () use ($assertNoFinalEvent, $mutant, $lastMutantProcess): MutantProcessContainer {
                    $assertNoFinalEvent();

                    return MutantProcessContainer::from($mutant, static fn (): MutantProcess => $lastMutantProcess);
                },
            )
        ;

        $framework = new CombinedTestFramework(new SequentialEvaluationStrategy(), $this->testFrameworkMock, $analysis);

        $runner = new MutationTestingRunner(
            $framework,
            $this->mutantFactoryMock,
            new ParallelProcessRunner(1, poll: 0),
            $this->eventDispatcher,
            $this->fileSystemMock,
            $this->diffSourceCodeMatcher,
            false,
            self::TIMEOUT,
            [],
        );

        $runner->run([$mutation]);

        $finishedEvents = array_values(
            array_filter(
                $this->eventDispatcher->getEvents(),
                static fn (object $event): bool => $event instanceof MutantProcessWasFinished,
            ),
        );

        $this->assertCount(1, $finishedEvents);
        $finishedEvent = $finishedEvents[0];

        $this->assertSame([$firstMutantProcess, $lastMutantProcess], $finishedEvent->executionResult->getEvaluationHistory());
        $this->assertSame(DetectionStatus::ERROR, $finishedEvent->executionResult->getDetectionStatus());
    }

    public function test_it_emits_a_final_result_when_the_framework_evaluates_without_a_process(): void
    {
        $mutation = $this->createMutation(0);
        $mutant = MutantBuilder::withCompleteTestData()->withMutation($mutation)->build();
        $attempt = new EvaluationAttemptResult('In-memory analyser', DetectionStatus::KILLED_BY_STATIC_ANALYSIS);
        $this->mutantFactoryMock->method('create')->willReturn($mutant);
        $this->testFrameworkMock->expects($this->once())->method('test')->with($this->identicalTo($mutant))->willReturn($attempt);
        $this->processRunnerMock->method('run')->willReturnCallback(
            /** @param iterable<MutantProcessContainer> $evaluations */
            static function (iterable $evaluations): iterable {
                foreach ($evaluations as $evaluation) {
                    $evaluation->markAsScheduled(1.0);
                    $evaluation->getCurrent();

                    yield $evaluation;
                }
            },
        );

        $this->runner->run([$mutation]);

        $finished = array_values(array_filter(
            $this->eventDispatcher->getEvents(),
            static fn (object $event): bool => $event instanceof MutantProcessWasFinished,
        ));

        $this->assertCount(1, $finished);
        $this->assertSame([$attempt], $finished[0]->executionResult->getEvaluationHistory());
        $this->assertSame(DetectionStatus::KILLED_BY_STATIC_ANALYSIS, $finished[0]->executionResult->getDetectionStatus());
    }

    public function test_it_emits_one_final_event_after_the_strategy_finishes_all_attempts(): void
    {
        $mutation = $this->createMutation(0);
        $mutant = MutantBuilder::withCompleteTestData()->withMutation($mutation)->build();
        $first = new EvaluationAttemptResult('Tests', DetectionStatus::ESCAPED);
        $last = new EvaluationAttemptResult('Analysis', DetectionStatus::ERROR);
        $this->mutantFactoryMock->method('create')->willReturn($mutant);
        $assertNoFinalEvent = function (): void {
            $finished = array_filter(
                $this->eventDispatcher->getEvents(),
                static fn (object $event): bool => $event instanceof MutantProcessWasFinished,
            );
            $this->assertSame([], $finished);
        };
        $this->testFrameworkMock->expects($this->once())->method('test')->willReturnCallback(
            static function () use ($assertNoFinalEvent, $first): EvaluationAttemptResult {
                $assertNoFinalEvent();

                return $first;
            },
        );
        $analysis = $this->createMock(TestFramework::class);
        $analysis->expects($this->once())->method('test')->willReturnCallback(
            static function () use ($assertNoFinalEvent, $last): EvaluationAttemptResult {
                $assertNoFinalEvent();

                return $last;
            },
        );
        $strategy = $this->createMock(EvaluationStrategy::class);
        $strategy
            ->expects($this->exactly(2))
            ->method('decide')
            ->willReturnMap([
                [[$first], true, new RunEvaluation()],
                [[$first, $last], false, new FinishEvaluation(DetectionStatus::ESCAPED)],
            ])
        ;
        $framework = new CombinedTestFramework($strategy, $this->testFrameworkMock, $analysis);
        $clock = new TimeSpy(100.0);
        $runner = new MutationTestingRunner(
            $framework,
            $this->mutantFactoryMock,
            new ParallelProcessRunner(1, 0, $clock, new ProcessQueue($clock)),
            $this->eventDispatcher,
            $this->fileSystemMock,
            $this->diffSourceCodeMatcher,
            false,
            self::TIMEOUT,
            [],
        );

        $runner->run([$mutation]);

        $finished = array_values(array_filter(
            $this->eventDispatcher->getEvents(),
            static fn (object $event): bool => $event instanceof MutantProcessWasFinished,
        ));
        $this->assertCount(1, $finished);
        $this->assertSame([$first, $last], $finished[0]->executionResult->getEvaluationHistory());
        $this->assertSame(DetectionStatus::ESCAPED, $finished[0]->executionResult->getDetectionStatus());
    }

    private function createDryRunMutantProcess(Mutant $mutant, string $testFrameworkName, DetectionStatus $status): MutantProcess
    {
        return new MutantProcess(
            new DryRunProcess([$testFrameworkName]),
            $mutant,
            $testFrameworkName,
            new FixedMutantProcessDetectionStatusResolver($status),
            includeErrorOutput: false,
        );
    }

    private function invokeMethod(string $methodName, mixed ...$args): mixed
    {
        $method = (new ReflectionClass($this->runner))->getMethod($methodName);

        return $method->invoke($method->isStatic() ? null : $this->runner, ...$args);
    }

    /**
     * @param class-string $expectedEventClass
     * @param array<object> $actualEvents
     */
    private function assertHasEvent(
        string $expectedEventClass,
        array $actualEvents,
    ): void {
        $this->assertContains(
            $expectedEventClass,
            array_map(get_class(...), $actualEvents),
        );
    }

    /**
     * @param array<MutationTestingWasStarted|MutationEvaluationWasStarted|MutationTestingWasFinished|MutantProcessWasFinished> $expectedEvents
     * @param array<MutationTestingWasStarted|MutationEvaluationWasStarted|MutationTestingWasFinished|MutantProcessWasFinished> $actualEvents
     */
    private function assertAreSameEvents(array $expectedEvents, array $actualEvents): void
    {
        $expectedClasses = [
            MutationTestingWasStarted::class,
            MutationEvaluationWasStarted::class,
            MutationTestingWasFinished::class,
            MutantProcessWasFinished::class,
        ];

        $assertionErrorMessage = sprintf(
            "Expected the following list of events (by class):%s\nGot:%s",
            $this->formatExpectedEvents($expectedEvents),
            $this->formatExpectedEvents($actualEvents),
        );

        foreach ($expectedEvents as $index => $expectedEvent) {
            $this->assertIsInstanceOfAny($expectedClasses, $expectedEvent);
            $this->assertArrayHasKey($index, $actualEvents, $assertionErrorMessage);

            $expectedEventClass = $expectedEvent::class;

            // Handle mocks
            foreach ($expectedClasses as $expectedClassName) {
                if ($expectedEvent instanceof $expectedClassName) {
                    $expectedEventClass = $expectedClassName;
                }
            }

            $event = $actualEvents[$index];
            $this->assertInstanceOf(
                $expectedEventClass,
                $event,
                $assertionErrorMessage,
            );

            if ($expectedEvent instanceof MutationTestingWasStarted) {
                /* @var MutationTestingWasStarted $event */
                $this->assertSame(
                    $expectedEvent->mutationCount,
                    // @phpstan-ignore property.notFound
                    $event->mutationCount,
                    'Mutation count is not matching',
                );
            }
        }

        $this->assertCount(count($expectedEvents), $actualEvents);
    }

    /**
     * @param string[] $expectedClasses
     */
    private function assertIsInstanceOfAny(array $expectedClasses, object $value): void
    {
        $this->assertGreaterThan(
            0,
            count($expectedClasses),
            'Expected to have at least one expected class',
        );

        foreach ($expectedClasses as $expectedClass) {
            if ($value instanceof $expectedClass) {
                return;
            }
        }

        $this->fail(sprintf(
            'Expected to be an instance of any of "%s" but got "%s" instead',
            implode('", "', $expectedClasses),
            $value::class,
        ));
    }

    /**
     * @param object[] $events
     */
    private function formatExpectedEvents(array $events): string
    {
        if ($events === []) {
            return ' Ø (no events)';
        }

        return "\n - " . implode(
            "\n - ",
            array_map(get_class(...), $events),
        );
    }

    private function buildCoveredMutantProcessContainer(): MutantProcessContainer
    {
        $process = $this->createConfiguredStub(
            MutantProcess::class,
            [
                'getResult' => DetectionStatus::ESCAPED,
                'getFinishedAt' => 1.0,
            ],
        );

        $container = MutantProcessContainer::from(
            MutantBuilder::withMinimalTestData()->build(),
            static fn (): MutantProcess => $process,
        );
        $container->markAsScheduled(0.0);

        return $container;
    }

    private function someIterable(?callable $callback = null): Callback
    {
        return $this->callback(static function (iterable $subject) use ($callback) {
            if ($callback !== null) {
                return $callback($subject);
            }

            return true;
        });
    }

    private function emptyIterable(): Callback
    {
        return $this->someIterable(static function (iterable $subject): bool {
            foreach ($subject as $value) {
                return false;
            }

            return true;
        });
    }

    /**
     * @param MutantProcessContainer[] $expected
     */
    private function iterableContaining(array $expected): Callback
    {
        return $this->someIterable(static function (iterable $subject) use ($expected): bool {
            $actual = [];

            foreach ($subject as $value) {
                $actual[] = $value->getCurrent();
            }

            $currents = array_map(
                static fn (MutantProcessContainer $pipe): MutantProcess|EvaluationAttemptResult => $pipe->getCurrent(),
                $expected,
            );

            return $currents === $actual;
        });
    }

    /**
     * @param float|list<float> $time Execution time of each test class covering the mutation
     */
    private function createMutation(int $i, float|array $time = 0.01, bool $coveredByTests = true): Mutation
    {
        $tests = [];

        if ($coveredByTests) {
            foreach ((array) $time as $index => $testTime) {
                $tests[] = new TestLocation(
                    sprintf('Foo%dTest::test_it_can_instantiate', $index),
                    sprintf('/path/to/acme/Foo%dTest.php', $index),
                    $testTime,
                );
            }
        }

        return new Mutation(
            'path/to/Foo' . $i . '.php',
            [],
            For_::class,
            MutatorName::getName(For_::class),
            [
                'startLine' => $i,
                'endLine' => 15,
                'startTokenPos' => 0,
                'endTokenPos' => 8,
                'startFilePos' => 2,
                'endFilePos' => 4,
            ],
            'Unknown',
            MutatedNode::wrap(new Node\Stmt\Nop()),
            0,
            $tests,
            [],
            '',
        );
    }
}
