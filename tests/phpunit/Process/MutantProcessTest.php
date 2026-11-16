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
use Infection\Mutant\EvaluationAttemptResult;
use Infection\Mutant\EvaluationAttemptResultFactory;
use Infection\Mutant\EvaluationProcessDetails;
use Infection\Process\MutantProcess;
use Infection\Tests\Mutant\FixedEvaluationAttemptResultFactory;
use Infection\Tests\Mutant\MutantBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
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

        $mutantProcess = new MutantProcess(
            $process,
            $mutant,
            new FixedEvaluationAttemptResultFactory(),
        );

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
        $startedAt = 10.0;
        $process = $this->createStub(Process::class);
        $process->method('getStartTime')->willReturn($startedAt);
        $mutantProcess = MutantProcessBuilder::withMinimalTestData()
            ->withProcess($process)
            ->build()
        ;
        // TODO: eventually we should use a clock here or pass the time to ::markAsFinished().
        $mutantProcess->markAsFinished();

        $expected = $mutantProcess->getFinishedAt() - $startedAt;

        $this->assertSame($expected, $mutantProcess->getWallTimeInSeconds());
    }

    public function test_it_reports_zero_wall_time_for_a_completed_dry_run_process(): void
    {
        $process = DryRunProcessBuilder::withMinimalTestData()->build();
        $process->start();

        $mutantProcess = MutantProcessBuilder::withMinimalTestData()
            ->withProcess($process)
            ->build()
        ;
        $mutantProcess->markAsFinished();

        $this->assertSame(0.0, $mutantProcess->getWallTimeInSeconds());
    }

    public function test_it_classifies_a_completed_attempt_once_and_retains_the_same_result(): void
    {
        $expected = new EvaluationAttemptResult(
            'PHPUnit',
            DetectionStatus::ESCAPED,
            'output',
            new EvaluationProcessDetails('phpunit', 1.25),
        );
        $factory = $this->createMock(EvaluationAttemptResultFactory::class);
        $process = MutantProcessBuilder::withMinimalTestData()
            ->withEvaluationAttemptResultFactory($factory)
            ->build()
        ;
        $factory->expects($this->once())->method('createFromProcess')->with($this->identicalTo($process))->willReturn($expected);
        $process->markAsFinished();

        $this->assertSame($expected, $process->getEvaluationAttemptResult());
        $this->assertSame($expected, $process->getEvaluationAttemptResult());
    }

    public function test_it_cannot_classify_an_unfinished_attempt(): void
    {
        $factory = $this->createMock(EvaluationAttemptResultFactory::class);
        $factory->expects($this->never())->method('createFromProcess');
        $process = MutantProcessBuilder::withMinimalTestData()
            ->withEvaluationAttemptResultFactory($factory)
            ->build()
        ;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot classify an evaluation before its process has finished.');

        $process->getEvaluationAttemptResult();
    }
}
