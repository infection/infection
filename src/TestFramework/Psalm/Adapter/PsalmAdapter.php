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

namespace Infection\TestFramework\Psalm\Adapter;

use function array_merge;
use Infection\Process\Factory\LazyMutantProcessFactory;
use Infection\StaticAnalysis\StaticAnalysisToolAdapter;
use Infection\TestFramework\Common\CommandLineBuilder;
use Infection\TestFramework\Common\Process\ProcessFactory;
use Infection\TestFramework\Common\VersionParser;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use Infection\TestFramework\Psalm\Process\PsalmMutantProcessFactory;
use Override;
use RuntimeException;
use Safe\Exceptions\PcreException;
use function sprintf;
use function str_contains;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

/**
 * @internal
 */
final class PsalmAdapter implements StaticAnalysisToolAdapter
{
    /**
     * @param list<string> $staticAnalysisToolOptions
     */
    public function __construct(
        private readonly ProcessFactory $processFactory,
        private readonly MutantProcessDetectionStatusResolver $detectionStatusResolver,
        private readonly string $staticAnalysisConfigPath,
        private readonly string $staticAnalysisToolExecutable,
        private readonly CommandLineBuilder $commandLineBuilder,
        private readonly VersionParser $versionParser,
        private readonly float $timeout,
        private readonly array $staticAnalysisToolOptions,
        private readonly ShellCommandRunner $shellCommandRunner,
        private ?string $version = null,
    ) {
    }

    #[Override]
    public function getName(): string
    {
        return 'Psalm';
    }

    /**
     * The mutant processes need the reference index that "--record-references" writes to the
     * cache of Psalm. Without it, or with other analysis options, they give no answer.
     *
     * @return string[]
     */
    #[Override]
    public function getInitialRunCommandLine(): array
    {
        $options = array_merge([
            "--config={$this->staticAnalysisConfigPath}",
            '--record-references',
            '--no-progress',
        ], $this->staticAnalysisToolOptions);

        return $this->commandLineBuilder->build(
            $this->staticAnalysisToolExecutable,
            [],
            $options,
        );
    }

    #[Override]
    public function createMutantProcessFactory(): LazyMutantProcessFactory
    {
        return new PsalmMutantProcessFactory(
            $this->processFactory,
            $this->detectionStatusResolver,
            $this->staticAnalysisConfigPath,
            $this->staticAnalysisToolExecutable,
            $this->commandLineBuilder,
            $this->timeout,
            $this->staticAnalysisToolOptions,
        );
    }

    /**
     * @throws PcreException|ProcessTimedOutException|RuntimeException|ProcessSignaledException|ProcessFailedException
     */
    #[Override]
    public function getVersion(): string
    {
        return $this->version ??= $this->versionParser->parse(
            $this->runPsalm('--version'),
        );
    }

    /**
     * Overlay analysis is experimental in Psalm. Its presence is checked instead of a version
     * number, so that development versions, which have no comparable number, are accepted too.
     *
     * @throws PcreException|ProcessTimedOutException|RuntimeException|ProcessSignaledException|ProcessFailedException
     */
    #[Override]
    public function assertMinimumVersionSatisfied(): void
    {
        if (str_contains($this->runPsalm('--help'), '--overlay=')) {
            return;
        }

        throw new RuntimeException(sprintf(
            'Infection requires Psalm 7.48 or newer, which has the "--overlay" option, but "%s" is installed.',
            $this->getVersion(),
        ));
    }

    /**
     * @throws ProcessTimedOutException|RuntimeException|ProcessSignaledException|ProcessFailedException
     */
    private function runPsalm(string $option): string
    {
        return $this->shellCommandRunner->mustRun(
            $this->commandLineBuilder->build(
                $this->staticAnalysisToolExecutable,
                [],
                [$option],
            ),
        );
    }
}
