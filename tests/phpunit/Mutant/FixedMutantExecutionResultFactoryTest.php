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

use Infection\Mutant\DetectionStatus;
use Infection\Process\MutantProcess;
use Infection\Tests\Mutation\MutationBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

#[CoversClass(FixedMutantExecutionResultFactory::class)]
#[CoversMethod(MutantProcess::class, 'getMutantExecutionResult')]
final class FixedMutantExecutionResultFactoryTest extends TestCase
{
    public function test_it_builds_a_result_for_a_process_that_has_not_run(): void
    {
        $process = new Process(['ptest']);
        $mutation = MutationBuilder::withCompleteTestData()
            ->withAttribute('startFilePos', 0)
            ->withAttribute('endFilePos', 0)
            ->build()
        ;
        $mutant = MutantBuilder::withCompleteTestData()
            ->withMutation($mutation)
            ->build()
        ;
        $factory = new FixedMutantExecutionResultFactory(
            'test run output',
            DetectionStatus::ERROR,
        );

        $mutantProcess = new MutantProcess($process, $mutant, $factory);

        $expected = MutantExecutionResultBuilder::withCompleteTestData()
            ->withProcessCommandLine($process->getCommandLine())
            ->withProcessOutput('test run output')
            ->withDetectionStatus(DetectionStatus::ERROR)
            ->withMutantHash($mutation->getHash())
            ->withProcessRuntime(0.0)
            ->build()
        ;

        $actual = $mutantProcess->getMutantExecutionResult();

        $this->assertEquals($expected, $actual);
    }
}
