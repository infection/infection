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
use Infection\Mutant\EvaluationAttemptResultFactory;
use Infection\Mutant\Mutant;
use Infection\Process\DryRunProcess;
use Infection\Process\MutantProcess;
use Infection\Tests\Mutant\FixedEvaluationAttemptResultFactory;
use Infection\Tests\Mutant\MutantBuilder;
use Symfony\Component\Process\Process;

final class MutantProcessBuilder
{
    private function __construct(
        private Process $process,
        private Mutant $mutant,
        private EvaluationAttemptResultFactory $evaluationAttemptResultFactory,
    ) {
    }

    public static function withMinimalTestData(): self
    {
        return new self(
            process: DryRunProcessBuilder::withMinimalTestData()->build(),
            mutant: MutantBuilder::withMinimalTestData()->build(),
            evaluationAttemptResultFactory: new FixedEvaluationAttemptResultFactory(
                DryRunProcess::PASSING_TEST_OUTPUT,
                DetectionStatus::NOT_COVERED,
            ),
        );
    }

    public static function withCompleteTestData(): self
    {
        return new self(
            process: DryRunProcessBuilder::withCompleteTestData()->build(),
            mutant: MutantBuilder::withCompleteTestData()->build(),
            evaluationAttemptResultFactory: new FixedEvaluationAttemptResultFactory(
                processOutput: DryRunProcess::PASSING_TEST_OUTPUT,
            ),
        );
    }

    public function withProcess(Process $process): self
    {
        $clone = clone $this;
        $clone->process = $process;

        return $clone;
    }

    public function withMutant(Mutant $mutant): self
    {
        $clone = clone $this;
        $clone->mutant = $mutant;

        return $clone;
    }

    public function withEvaluationAttemptResultFactory(EvaluationAttemptResultFactory $evaluationAttemptResultFactory): self
    {
        $clone = clone $this;
        $clone->evaluationAttemptResultFactory = $evaluationAttemptResultFactory;

        return $clone;
    }

    public function build(): MutantProcess
    {
        return new MutantProcess(
            $this->process,
            $this->mutant,
            $this->evaluationAttemptResultFactory,
        );
    }
}
