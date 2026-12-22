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

namespace Infection\TestFramework\Psalm\Process;

use function array_merge;
use Infection\Mutant\Mutant;
use Infection\Process\Factory\LazyMutantProcessFactory;
use Infection\Process\MutantProcess;
use Infection\TestFramework\Common\CommandLineBuilder;
use Infection\TestFramework\Common\Process\ProcessFactory;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use function max;
use Override;

/**
 * @internal
 */
final readonly class PsalmMutantProcessFactory implements LazyMutantProcessFactory
{
    /**
     * Psalm has to give up before Infection stops it, so that it can stop the processes it
     * started. It may need one more second after its own timeout.
     */
    private const float OVERLAY_TIMEOUT_MARGIN = 2.0;

    private const float MINIMUM_OVERLAY_TIMEOUT_RATIO = 0.5;

    /**
     * @param list<string> $staticAnalysisToolOptions
     */
    public function __construct(
        private ProcessFactory $processFactory,
        private MutantProcessDetectionStatusResolver $detectionStatusResolver,
        private string $staticAnalysisConfigPath,
        private string $staticAnalysisToolExecutable,
        private CommandLineBuilder $commandLineBuilder,
        private float $timeout,
        private array $staticAnalysisToolOptions,
    ) {
    }

    #[Override]
    public function create(Mutant $mutant): MutantProcess
    {
        $process = $this->processFactory->create(
            command: $this->getMutantCommandLine(
                $mutant->getFilePath(),
                $mutant->getMutation()->getOriginalFilePath(),
            ),
            timeout: $this->timeout,
        );

        return new MutantProcess(
            $process,
            $mutant,
            'Psalm',
            $this->detectionStatusResolver,
            includeErrorOutput: true,
        );
    }

    /**
     * @return string[]
     */
    private function getMutantCommandLine(
        string $mutatedFilePath,
        string $originalFilePath,
    ): array {
        $options = array_merge(
            [
                "--config={$this->staticAnalysisConfigPath}",
                "--overlay={$originalFilePath}={$mutatedFilePath}",
            ],
            $this->getTimeoutOptions(),
            [
                '--output-format=json',
                '--threads=1',
                '--no-progress',
            ],
            $this->staticAnalysisToolOptions,
        );

        return $this->commandLineBuilder->build(
            $this->staticAnalysisToolExecutable,
            [],
            $options,
        );
    }

    /**
     * @return list<string>
     */
    private function getTimeoutOptions(): array
    {
        // Infection has no timeout then, and Psalm rejects "--overlay-timeout=0".
        if ($this->timeout === 0.0) {
            return [];
        }

        $overlayTimeout = max(
            $this->timeout - self::OVERLAY_TIMEOUT_MARGIN,
            $this->timeout * self::MINIMUM_OVERLAY_TIMEOUT_RATIO,
        );

        return ["--overlay-timeout={$overlayTimeout}"];
    }
}
