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
use function Safe\json_encode;
use function str_contains;
use function str_starts_with;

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
        $mutatedFilePath = $mutant->getFilePath();
        $originalFilePath = $mutant->getMutation()->getOriginalFilePath();

        // Psalm splits "--overlay=ORIGINAL=REPLACEMENT" at the first equals sign.
        $sendsOverlayAsInput = str_contains($originalFilePath, '=');

        $process = $this->processFactory->create(
            command: $this->getMutantCommandLine(
                $sendsOverlayAsInput
                    ? '--overlays-from=-'
                    : "--overlay={$originalFilePath}={$mutatedFilePath}",
            ),
            timeout: $this->timeout,
        );

        if ($sendsOverlayAsInput) {
            $process->setInput(json_encode([
                'overlays' => [
                    ['path' => $originalFilePath, 'replacement' => $mutatedFilePath],
                ],
            ]));
        }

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
    private function getMutantCommandLine(string $overlayOption): array
    {
        $options = array_merge(
            [
                "--config={$this->staticAnalysisConfigPath}",
                $overlayOption,
                "--overlay-timeout={$this->getOverlayTimeout()}",
                '--output-format=json',
                '--no-progress',
            ],
            $this->getThreadsOptions(),
            $this->staticAnalysisToolOptions,
        );

        return $this->commandLineBuilder->build(
            $this->staticAnalysisToolExecutable,
            [],
            $options,
        );
    }

    private function getOverlayTimeout(): float
    {
        return max(
            $this->timeout - self::OVERLAY_TIMEOUT_MARGIN,
            $this->timeout * self::MINIMUM_OVERLAY_TIMEOUT_RATIO,
        );
    }

    /**
     * Psalm rejects "--threads" when it is given twice.
     *
     * @return list<string>
     */
    private function getThreadsOptions(): array
    {
        foreach ($this->staticAnalysisToolOptions as $option) {
            if (str_starts_with($option, '--threads=')) {
                return [];
            }
        }

        return ['--threads=1'];
    }
}
