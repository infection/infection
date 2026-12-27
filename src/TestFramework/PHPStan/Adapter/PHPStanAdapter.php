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
use function explode;
use Infection\AbstractTestFramework\InvalidVersion;
use Infection\Mutant\Mutant;
use Infection\Process\MutantProcess;
use Infection\Process\MutantProcessContainer;
use Infection\TestFramework\Common\CommandLineBuilder;
use Infection\TestFramework\Common\InitialTestsRunner;
use Infection\TestFramework\Common\Process\ProcessFactory;
use Infection\TestFramework\Common\Throwable\InitialTestsFailed;
use Infection\TestFramework\Common\Throwable\UnsupportedVersion;
use Infection\TestFramework\Common\VersionParser;
use Infection\TestFramework\Contracts\InitialRunResults;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use Infection\TestFramework\Contracts\StaticAnalysisTestFramework;
use Infection\TestFramework\Contracts\TestFramework;
use Infection\TestFramework\PHPStan\Logger\PHPStanLogger;
use Infection\TestFramework\PHPStan\Process\PHPStanMutantProcessFactory;
use Override;
use function sprintf;
use function str_starts_with;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Exception\RuntimeException as SymfonyProcessRuntimeException;
use function version_compare;

/**
 * @internal
 */
final class PHPStanAdapter implements StaticAnalysisTestFramework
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
    private const array PHP_EXTRA_ARGS = ['-d memory_limit=-1'];

    private const int VERSION_1 = 1;

    private const int VERSION_2 = 2;

    /**
     * @param list<string> $staticAnalysisToolOptions
     */
    public function __construct(
        private readonly ProcessFactory $processFactory,
        private readonly Filesystem $fileSystem,
        private readonly MutantProcessDetectionStatusResolver $detectionStatusResolver,
        private readonly string $staticAnalysisConfigPath,
        private readonly string $staticAnalysisToolExecutable,
        private readonly CommandLineBuilder $commandLineBuilder,
        private readonly VersionParser $versionParser,
        private readonly float $timeout,
        private readonly string $tmpDir,
        private readonly array $staticAnalysisToolOptions,
        private readonly ShellCommandRunner $shellCommandRunner,
        private readonly InitialTestsRunner $initialTestsRunner,
        private readonly PHPStanLogger $logger,
        private ?string $version = null,
    ) {
    }

    #[Override]
    public function getName(): string
    {
        return 'PHPStan';
    }

    /**
     * @throws InitialTestsFailed
     * @throws SymfonyProcessRuntimeException When the initial command cannot complete.
     */
    #[Override]
    public function executeInitialRun(): InitialRunResults
    {
        $process = $this->initialTestsRunner->run(
            $this,
            $this->getInitialRunCommandLine(),
            testFrameworkType: 'static analysis',
        );

        return new InitialRunResults($process->stdout, null);
    }

    #[Override]
    public function test(Mutant $mutant): MutantProcessContainer
    {
        $factory = new PHPStanMutantProcessFactory(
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

        return MutantProcessContainer::from(
            $mutant,
            static fn (): MutantProcess => $factory->create($mutant),
        );
    }

    #[Override]
    public function hasJUnitReport(): bool
    {
        return false;
    }

    #[Override]
    public function getVersion(): string
    {
        if ($this->version !== null) {
            return $this->version;
        }

        try {
            $this->version = $this->retrieveVersion();
        } catch (SymfonyProcessRuntimeException $exception) {
            $this->logger->logVersionDetectionFailure($exception);

            $this->version = TestFramework::UNKNOWN_VERSION;
        }

        return $this->version;
    }

    #[Override]
    public function checkRequirements(): void
    {
        try {
            $version = $this->getVersion();
        } catch (InvalidVersion $exception) {
            throw new UnsupportedVersion(
                $exception->getMessage(),
                previous: $exception,
            );
        }

        if ($version === TestFramework::UNKNOWN_VERSION) {
            return;
        }

        // running on phpstan-src itself
        if (str_starts_with($version, 'dev-')) {
            return;
        }

        $majorVersion = (int) explode('.', $version)[0];

        // we assume all versions greater than 2.1.17 have needed functionality
        if ($majorVersion > self::VERSION_2) {
            return;
        }

        if (
            $majorVersion === self::VERSION_2
            && (
                version_compare($version, '2.1.17', '>=')
                || str_starts_with($version, '2.1.x-dev') // allow dev versions for development
            )
        ) {
            return;
        }

        if (
            $majorVersion === self::VERSION_1
            && (
                version_compare($version, '1.12.27', '>=')
                || str_starts_with($version, '1.12.x-dev') // allow dev versions for development
            )
        ) {
            return;
        }

        throw new UnsupportedVersion(sprintf(
            'Infection requires PHPStan version >=1.12.27 or >=2.1.17, but "%s" is installed.',
            $version,
        ));
    }

    /**
     * @return string[]
     */
    private function getInitialRunCommandLine(): array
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

    /**
     * @throws InvalidVersion
     * @throws SymfonyProcessRuntimeException
     */
    private function retrieveVersion(): string
    {
        $testFrameworkVersionExecutable = $this->commandLineBuilder->build(
            $this->staticAnalysisToolExecutable,
            self::PHP_EXTRA_ARGS,
            ['--version'],
        );

        return $this->versionParser->parse(
            $this->shellCommandRunner->mustRun($testFrameworkVersionExecutable),
        );
    }
}
