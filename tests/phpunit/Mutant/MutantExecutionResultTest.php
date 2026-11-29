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
use Infection\Mutant\MutantExecutionResult;
use Infection\Process\MutantProcess;
use Later\Interfaces\Deferred;
use function Later\later;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

#[CoversClass(MutantExecutionResult::class)]
final class MutantExecutionResultTest extends TestCase
{
    public function test_it_retains_attempt_evidence_without_forcing_deferred_values(): void
    {
        $fakeDeferred = $this->createFakeDeferred();

        $analysis = $this->createConfiguredStub(
            MutantProcess::class,
            [
                'getProcess' => Process::fromShellCommandline('phpstan'),
                'getResultOutput' => 'analysis failed',
                'getWallTimeInSeconds' => 0.5,
            ],
        );
        $history = [
            $this->createStub(MutantProcess::class),
            $analysis,
        ];

        $result = MutantExecutionResult::createFromEvaluation(
            MutantBuilder::withCompleteTestData()
                ->withDiff($fakeDeferred)
                ->withMutatedCode($fakeDeferred)
                ->build(),
            DetectionStatus::ERROR,
            $history,
        );

        $this->assertSame(DetectionStatus::ERROR, $result->getDetectionStatus());
        $this->assertSame($history, $result->getEvaluationHistory());
        $this->assertSame('phpstan', $result->getProcessCommandLine());
        $this->assertSame('analysis failed', $result->getProcessOutput());
        $this->assertSame(0.5, $result->getProcessRuntime());
    }

    /**
     * @return Deferred<string>
     */
    private function createFakeDeferred(): Deferred
    {
        return later(function (): iterable {
            yield $this->fail('The mutant diff and mutated code must remain deferred.');
        });
    }
}
