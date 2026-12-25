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

use Closure;
use Infection\Mutant\DetectionStatus;
use Infection\Mutant\TestSuiteMutantDetectionStatusResolver;
use Infection\Process\DryRunProcess;
use Infection\Process\MutantProcess;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use Infection\Testing\TestFramework\Debug\FixedMutantProcessDetectionStatusResolver;
use Infection\Tests\Mutant\MutantBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use WeakReference;
use Webmozart\Assert\InvalidArgumentException;

#[CoversClass(MutantProcess::class)]
final class MutantProcessTest extends TestCase
{
    public function test_it_delegates_execution_to_the_process(): void
    {
        $env = ['INFECTION' => '1', 'TEST_TOKEN' => 3];

        $process = $this->createMock(Process::class);
        $process
            ->expects($this->once())
            ->method('start')
            ->with(null, $env)
        ;
        $process
            ->expects($this->exactly(2))
            ->method('isRunning')
            ->willReturn(true, false)
        ;
        $process
            ->expects($this->once())
            ->method('checkTimeout')
        ;

        $mutantProcess = MutantProcessBuilder::withMinimalTestData()
            ->withProcess($process)
            ->build()
        ;

        $mutantProcess->start($env);
        $this->assertTrue($mutantProcess->isRunning());

        $mutantProcess->checkTimeout();
        $this->assertFalse($mutantProcess->isRunning());
    }

    /**
     * @param Closure(MutantProcess): void $operation
     */
    #[DataProvider('operationProvider')]
    public function test_it_rejects_changes_after_completion(Closure $operation): void
    {
        $mutantProcess = MutantProcessBuilder::withCompleteTestData()->build();
        $mutantProcess->markAsFinished(2.0);

        $this->expectExceptionObject(
            new InvalidArgumentException('The mutant process has already finished.'),
        );

        $operation($mutantProcess);
    }

    public static function operationProvider(): iterable
    {
        yield 'restart' => [static fn (MutantProcess $mutantProcess) => $mutantProcess->start([])];

        yield 'check timeout' => [static fn (MutantProcess $mutantProcess) => $mutantProcess->checkTimeout()];

        yield 'mark as timed out' => [static fn (MutantProcess $mutantProcess) => $mutantProcess->markAsTimedOut()];

        yield 'finish again' => [static fn (MutantProcess $mutantProcess) => $mutantProcess->markAsFinished(3.0)];
    }

    public function test_it_exposes_its_state(): void
    {
        $process = DryRunProcessBuilder::withMinimalTestData()->build();
        $mutantProcess = MutantProcessBuilder::withMinimalTestData()
            ->withProcess($process)
            ->withTestFrameworkName('Evaluator')
            ->build()
        ;

        $this->assertSame('Evaluator', $mutantProcess->getTestFrameworkName());
        $this->assertSame($process->getCommandLine(), $mutantProcess->getCommandLine());
        $this->assertFalse($mutantProcess->isTimedOut());
    }

    public function test_it_can_be_marked_as_timed_out(): void
    {
        $mutantProcess = MutantProcessBuilder::withMinimalTestData()->build();
        $mutantProcess->markAsTimedOut();

        $this->assertTrue($mutantProcess->isTimedOut());
    }

    public function test_it_reports_wall_time_in_seconds_from_start_to_observed_completion(): void
    {
        $process = $this->createStub(Process::class);
        $process->method('getStartTime')->willReturn(10.0);
        $mutantProcess = MutantProcessBuilder::withMinimalTestData()
            ->withProcess($process)
            ->build()
        ;
        $mutantProcess->markAsFinished(12.5);

        $this->assertSame(12.5, $mutantProcess->getFinishedAt());
        $this->assertSame(2.5, $mutantProcess->getWallTimeInSeconds());
    }

    public function test_it_reports_zero_wall_time_for_a_completed_dry_run_process(): void
    {
        $process = DryRunProcessBuilder::withMinimalTestData()->build();
        $process->start();

        $mutantProcess = MutantProcessBuilder::withMinimalTestData()
            ->withProcess($process)
            ->build()
        ;
        $mutantProcess->markAsFinished(1.0);

        $this->assertSame($process->getCommandLine(), $mutantProcess->getCommandLine());
        $this->assertSame(0.0, $mutantProcess->getWallTimeInSeconds());
    }

    public function test_it_resolves_detection_status_once_after_the_process_finishes(): void
    {
        $process = $this->createStub(Process::class);
        $process->method('getOutput')->willReturn('output');
        $process->method('getExitCode')->willReturn(0);
        $resolver = $this->createMock(MutantProcessDetectionStatusResolver::class);
        $resolver
            ->expects($this->once())
            ->method('resolve')
            ->with('output', 0, true)
            ->willReturn(DetectionStatus::ESCAPED)
        ;
        $mutantProcess = MutantProcessBuilder::withMinimalTestData()
            ->withProcess($process)
            ->withDetectionStatusResolver($resolver)
            ->build()
        ;
        $mutantProcess->markAsTimedOut();
        $mutantProcess->markAsFinished(1.0);

        $this->assertSame(DetectionStatus::ESCAPED, $mutantProcess->getResult());
        $this->assertSame(DetectionStatus::ESCAPED, $mutantProcess->getResult());
    }

    #[DataProvider('resultOutputProvider')]
    public function test_it_reads_the_configured_output_streams(bool $includeErrorOutput, string $expected): void
    {
        $process = $this->createStub(Process::class);
        $process->method('getOutput')->willReturn("test output\n");
        $process->method('getErrorOutput')->willReturn("stderr\n");
        $mutantProcess = MutantProcessBuilder::withMinimalTestData()
            ->withProcess($process)
            ->withIncludeErrorOutput($includeErrorOutput)
            ->build()
        ;
        $mutantProcess->markAsFinished(1.0);

        $this->assertSame($expected, $mutantProcess->getResultOutput());
    }

    public static function resultOutputProvider(): iterable
    {
        yield 'test framework stdout' => [false, "test output\n"];

        yield 'static analysis stdout and stderr' => [true, "test output\n\n\nstderr"];
    }

    public function test_it_cannot_resolve_detection_status_before_the_process_finishes(): void
    {
        $resolver = $this->createMock(MutantProcessDetectionStatusResolver::class);
        $resolver->expects($this->never())->method('resolve');
        $mutantProcess = MutantProcessBuilder::withMinimalTestData()
            ->withDetectionStatusResolver($resolver)
            ->build()
        ;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot resolve the detection status before the mutant process has finished.');

        $mutantProcess->getResult();
    }

    public function test_it_records_when_completion_is_observed(): void
    {
        $mutantProcess = MutantProcessBuilder::withMinimalTestData()->build();

        $this->assertSame(0.0, $mutantProcess->getFinishedAt());

        $mutantProcess->markAsFinished(100.25);

        $this->assertSame(100.25, $mutantProcess->getFinishedAt());
    }

    public function test_it_releases_execution_resources_while_preserving_the_completed_evaluation_attempt(): void
    {
        $process = DryRunProcessBuilder::withCompleteTestData()->build();
        $mutant = MutantBuilder::withCompleteTestData()->build();
        $resolver = new TestSuiteMutantDetectionStatusResolver(
            new FixedMutantProcessDetectionStatusResolver(DetectionStatus::ESCAPED),
            $mutant,
            $process->getTimeout(),
        );

        $mutantProcess = MutantProcessBuilder::withMinimalTestData()
            ->withProcess($process)
            ->withDetectionStatusResolver($resolver)
            ->build()
        ;

        $processReference = WeakReference::create($process);
        $resolverReference = WeakReference::create($resolver);
        $mutantReference = WeakReference::create($mutant);
        $command = $process->getCommandLine();
        unset($process, $resolver, $mutant);

        $mutantProcess->markAsFinished(2.0);

        $this->assertNull($processReference->get());
        $this->assertNull($resolverReference->get());
        $this->assertNull($mutantReference->get());
        $this->assertSame($command, $mutantProcess->getCommandLine());
        $this->assertSame(DryRunProcess::PASSING_TEST_OUTPUT, $mutantProcess->getResultOutput());
        $this->assertSame(DetectionStatus::ESCAPED, $mutantProcess->getResult());
        $this->assertSame(0.0, $mutantProcess->getWallTimeInSeconds());
        $this->assertFalse($mutantProcess->isRunning());
    }
}
