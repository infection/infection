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

use Infection\Mutant\DetectionStatus;
use Infection\Process\MutantProcess;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use Infection\Tests\Mutant\MutantBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Webmozart\Assert\InvalidArgumentException;

#[CoversClass(MutantProcess::class)]
final class MutantProcessTest extends TestCase
{
    public function test_it_exposes_its_state(): void
    {
        $process = DryRunProcessBuilder::withMinimalTestData()->build();
        $mutant = MutantBuilder::withMinimalTestData()->build();
        $mutantProcess = MutantProcessBuilder::withMinimalTestData()
            ->withProcess($process)
            ->withMutant($mutant)
            ->withTestFrameworkName('Evaluator')
            ->build()
        ;

        $this->assertSame('Evaluator', $mutantProcess->getTestFrameworkName());
        $this->assertSame($process, $mutantProcess->getProcess());
        $this->assertSame($mutant, $mutantProcess->getMutant());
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

        $this->assertSame($process, $mutantProcess->getProcess());
        $this->assertNull($mutantProcess->getStopSignal());
        $this->assertSame(0.0, $mutantProcess->getWallTimeInSeconds());
    }

    public function test_it_resolves_detection_status_once_after_the_process_finishes(): void
    {
        $process = $this->createStub(Process::class);
        $process->method('getOutput')->willReturn('output');
        $process->method('getExitCode')->willReturn(0);
        $process->method('getErrorOutput')->willReturn('stderr');
        $process->method('hasBeenStopped')->willReturn(true);
        $process->method('getStopSignal')->willReturn(19);
        $resolver = $this->createMock(MutantProcessDetectionStatusResolver::class);
        $resolver
            ->expects($this->once())
            ->method('tryToResolve')
            ->with('output', 'stderr', 0, true, 19)
            ->willReturn(DetectionStatus::ESCAPED)
        ;
        $mutantProcess = MutantProcessBuilder::withMinimalTestData()
            ->withProcess($process)
            ->withDetectionStatusResolver($resolver)
            ->build()
        ;
        $mutantProcess->markAsTimedOut();
        $mutantProcess->markAsFinished(1.0);
        $this->assertSame(19, $mutantProcess->getStopSignal());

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
        $resolver->expects($this->never())->method('tryToResolve');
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

    public function test_it_rejects_a_completed_process_with_no_exit_code(): void
    {
        $process = $this->createStub(Process::class);
        $process->method('getExitCode')->willReturn(null);
        $attempt = MutantProcessBuilder::withMinimalTestData()->withProcess($process)->build();
        $attempt->markAsFinished(1.0);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A completed process must have an exit code.');

        $attempt->getResult();
    }
}
