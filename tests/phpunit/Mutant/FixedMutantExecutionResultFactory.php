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
use Infection\Mutant\MutantExecutionResultFactory;
use Infection\Process\MutantProcess;
use Override;

final readonly class FixedMutantExecutionResultFactory implements MutantExecutionResultFactory
{
    public function __construct(
        private string $processOutput = '',
        private DetectionStatus $detectionStatus = DetectionStatus::ESCAPED,
    ) {
    }

    #[Override]
    public function createFromProcess(MutantProcess $mutantProcess): MutantExecutionResult
    {
        $process = $mutantProcess->getProcess();
        $mutant = $mutantProcess->getMutant();
        $mutation = $mutant->getMutation();

        return new MutantExecutionResult(
            processCommandLine: $process->getCommandLine(),
            processOutput: $this->processOutput,
            detectionStatus: $this->detectionStatus,
            mutantDiff: $mutant->getDiff(),
            mutantHash: $mutation->getHash(),
            mutatorClass: $mutation->getMutatorClass(),
            mutatorName: $mutation->getMutatorName(),
            originalFilePath: $mutation->getOriginalFilePath(),
            originalStartingLine: $mutation->getOriginalStartingLine(),
            originalEndingLine: $mutation->getOriginalEndingLine(),
            originalStartFilePosition: $mutation->getOriginalStartFilePosition(),
            originalEndFilePosition: $mutation->getOriginalEndFilePosition(),
            originalCode: $mutant->getPrettyPrintedOriginalCode(),
            mutatedCode: $mutant->getMutatedCode(),
            tests: $mutant->getTests(),
            processRuntime: 0.0,
        );
    }
}
