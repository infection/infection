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

namespace Infection\TestFramework\PHPStan\Adapter;

use function array_merge;
use Infection\AbstractTestFramework\InvalidVersion;
use Infection\Process\Factory\LazyMutantProcessFactory;
use Infection\StaticAnalysis\StaticAnalysisToolAdapter;
use Infection\TestFramework\Common\CommandLineBuilder;
use Infection\TestFramework\Common\Process\ProcessFactory;
use Infection\TestFramework\Common\Version\VersionFactory;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use Infection\TestFramework\PHPStan\Process\PHPStanMutantProcessFactory;
use Infection\TestFramework\PHPStan\Version\Version;
use Override;
use RuntimeException;
use function sprintf;
use Symfony\Component\Filesystem\Filesystem;

/**
 * @internal
 */
final class PHPStanAdapter implements StaticAnalysisToolAdapter
{
    /**
     * At the time of writing, `-d memory_limit`, which sets the main process's memory limit, is
     * inherited by its sub-processes. When `--memory-limit` is passed, PHPStan attempts to set the
     * memory limit only after starting a sub-process. If the inherited limit is too low, the
     * sub-process may crash before PHPStan can apply the requested limit.
     *
     * For now, remove the memory limit from the main PHPStan process and its sub-processes.
     *
     * @see https://github.com/phpstan/phpstan-src/blob/3f716d44cde31076dc33a2f835872d7e2d26f0e7/src/Process/ProcessHelper.php#L41-L44
     */
    public const array PHP_EXTRA_ARGS = ['-d memory_limit=-1'];

    private ?Version $version = null;

    /**
     * @param VersionFactory<Version> $versionFactory
     * @param list<string> $staticAnalysisToolOptions
     */
    public function __construct(
        private readonly ProcessFactory $processFactory,
        private readonly Filesystem $fileSystem,
        private readonly MutantProcessDetectionStatusResolver $detectionStatusResolver,
        private readonly string $staticAnalysisConfigPath,
        private readonly string $staticAnalysisToolExecutable,
        private readonly CommandLineBuilder $commandLineBuilder,
        private readonly VersionFactory $versionFactory,
        private readonly float $timeout,
        private readonly string $tmpDir,
        private readonly array $staticAnalysisToolOptions,
    ) {
    }

    #[Override]
    public function getName(): string
    {
        return 'PHPStan';
    }

    /**
     * @return string[]
     */
    #[Override]
    public function getInitialRunCommandLine(): array
    {
        // we can't rely on stderr because it's used for other output (non-error)
        // see https://github.com/phpstan/phpstan/issues/11352#issuecomment-2233403781

        $options = array_merge([
            "--configuration={$this->staticAnalysisConfigPath}",
            // todo [phpstan-integration] add --stop-on-first-error when it's implemented on PHPStan side
        ], $this->staticAnalysisToolOptions);

        return $this->commandLineBuilder->build(
            $this->staticAnalysisToolExecutable,
            self::PHP_EXTRA_ARGS,
            $options,
        );
    }

    #[Override]
    public function createMutantProcessFactory(): LazyMutantProcessFactory
    {
        return new PHPStanMutantProcessFactory(
            $this->processFactory,
            $this->fileSystem,
            $this->detectionStatusResolver,
            $this->staticAnalysisConfigPath,
            $this->staticAnalysisToolExecutable,
            $this->commandLineBuilder,
            $this->timeout,
            $this->tmpDir,
            $this->staticAnalysisToolOptions,
        );
    }

    #[Override]
    public function getVersion(): string
    {
        return $this->getDetectedVersion()->value;
    }

    /**
     * @throws RuntimeException
     */
    #[Override]
    public function assertMinimumVersionSatisfied(): void
    {
        $version = $this->getDetectedVersion();

        if ($version->isSupported()) {
            return;
        }

        throw new RuntimeException(
            sprintf(
                'Infection requires PHPStan version >=%s or >=%s, but "%s" is installed.',
                Version::MINIMUM_VERSION_SUPPORTED_1_X,
                Version::MINIMUM_VERSION_SUPPORTED_2_X,
                $version->value,
            ),
        );
    }

    /**
     * @throws InvalidVersion
     */
    private function getDetectedVersion(): Version
    {
        return $this->version ??= $this->versionFactory->detect();
    }
}
