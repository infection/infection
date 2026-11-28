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
use Infection\Process\DryRunProcess;
use Infection\Process\Factory\LazyMutantProcessFactory;
use Infection\Process\MutantProcessContainer;
use Infection\Tests\Mutant\FixedMutantExecutionResultFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MutantProcessContainer::class)]
final class MutantProcessContainerTest extends TestCase
{
    public function test_it_exposes_the_initial_process_when_no_follow_up_is_configured(): void
    {
        $initialProcess = MutantProcessBuilder::withMinimalTestData()->build();

        $container = new MutantProcessContainer($initialProcess, []);

        $this->assertSame($initialProcess, $container->getCurrent());
        $this->assertFalse($container->hasNext());
    }

    public function test_it_has_no_next_process_when_the_mutant_was_killed(): void
    {
        $initialProcess = MutantProcessBuilder::withMinimalTestData()
            ->withMutantExecutionResultFactory(
                new FixedMutantExecutionResultFactory(detectionStatus: DetectionStatus::KILLED_BY_TESTS),
            )
            ->build()
        ;
        $followUpFactory = $this->createMock(LazyMutantProcessFactory::class);
        $followUpFactory
            ->expects($this->never())
            ->method('create')
        ;

        $container = new MutantProcessContainer($initialProcess, [$followUpFactory]);

        $this->assertFalse($container->hasNext());
    }

    public function test_it_advances_to_the_next_process_when_the_mutant_escaped(): void
    {
        $builder = MutantProcessBuilder::withMinimalTestData()
            ->withMutantExecutionResultFactory(new FixedMutantExecutionResultFactory())
        ;
        $initialProcess = $builder->build();
        $nextProcess = $builder
            ->withProcess(new DryRunProcess(['static-analysis']))
            ->build()
        ;

        $mutant = $initialProcess->getMutant();
        $followUpFactory = $this->createMock(LazyMutantProcessFactory::class);
        $followUpFactory
            ->expects($this->once())
            ->method('create')
            ->with($this->identicalTo($mutant))
            ->willReturn($nextProcess)
        ;

        $container = new MutantProcessContainer($initialProcess, [$followUpFactory]);

        $this->assertTrue($container->hasNext());

        $createdProcess = $container->createNext();

        $this->assertSame($nextProcess, $createdProcess);
        $this->assertSame($nextProcess, $container->getCurrent());
        $this->assertFalse($container->hasNext());
    }
}
