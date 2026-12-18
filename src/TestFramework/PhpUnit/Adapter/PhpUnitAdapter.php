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

namespace Infection\TestFramework\PhpUnit\Adapter;

use function array_map;
use function array_unshift;
use function explode;
use function implode;
use function in_array;
use Infection\AbstractTestFramework\InvalidVersion;
use Infection\AbstractTestFramework\SyntaxErrorAware;
use Infection\AbstractTestFramework\TestFrameworkAdapter;
use Infection\Config\ValueProvider\PCOVDirectoryProvider;
use Infection\Configuration\Configuration;
use Infection\Mutant\Mutant;
use Infection\Process\Factory\MutantProcessContainerFactory;
use Infection\Process\MutantProcessContainer;
use Infection\Process\Runner\InitialTestsRunner;
use Infection\TestFramework\Common\CommandLineBuilder;
use Infection\TestFramework\Common\Throwable\InitialTestsFailed;
use Infection\TestFramework\Common\Version\VersionFactory;
use Infection\TestFramework\Contracts\InitialRunResults;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use Infection\TestFramework\Contracts\TestFramework;
use Infection\TestFramework\Coverage\CoverageChecker;
use Infection\TestFramework\Coverage\CoverageCheckerFactory;
use Infection\TestFramework\PhpUnit\CommandLine\ArgumentsAndOptionsBuilder;
use Infection\TestFramework\PhpUnit\CommandLine\TestFrameworkExtraArgs;
use Infection\TestFramework\PhpUnit\Config\Builder\InitialConfigBuilder;
use Infection\TestFramework\PhpUnit\Config\Builder\MutationConfigBuilder;
use Infection\TestFramework\PhpUnit\Config\InvalidPhpUnitConfiguration;
use Infection\TestFramework\PhpUnit\Log\PhpUnitLogger;
use Infection\TestFramework\PhpUnit\MemoryLimiter;
use Infection\TestFramework\PhpUnit\Mutant\PHPUnitMutantDetectionStatusResolver;
use Infection\TestFramework\PhpUnit\Version\Version;
use Infection\TestFramework\TestFrameworkExtraOptionsFilter;
use Override;
use function Safe\preg_match;
use function sprintf;
use function str_starts_with;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Exception\RuntimeException as SymfonyProcessRuntimeException;
use function trim;
use UnexpectedValueException;
use Webmozart\Assert\Assert;

/**
 * @internal
 */
final class PhpUnitAdapter implements SyntaxErrorAware, TestFramework, TestFrameworkAdapter
{
    public const string COVERAGE_DIR = 'coverage-xml';

    private const int CONFIGURATION_VALIDATION_TIMEOUT_IN_SECONDS = 2;

    private readonly CoverageChecker $coverageChecker;

    private ?Version $version = null;

    private string $initialJsonReport;

    /**
     * @param VersionFactory<Version> $versionFactory
     */
    public function __construct(
        private readonly string $testFrameworkExecutable,
        private readonly string $tmpDir,
        private readonly string $jUnitFilePath,
        private readonly PCOVDirectoryProvider $pcovDirectoryProvider,
        private readonly TurbocovCollectPathsProvider $turbocovCollectPathsProvider,
        private readonly InitialConfigBuilder $initialConfigBuilder,
        private readonly MutationConfigBuilder $mutationConfigBuilder,
        private readonly ArgumentsAndOptionsBuilder $argumentsAndOptionsBuilder,
        private readonly ShellCommandRunner $shellCommandRunner,
        private readonly CommandLineBuilder $commandLineBuilder,
        private readonly string $testFrameworkConfigPath,
        private readonly PhpUnitLogger $logger,
        CoverageCheckerFactory $coverageCheckerFactory,
        private readonly InitialTestsRunner $initialTestsRunner,
        private readonly Configuration $config,
        private readonly MutantProcessContainerFactory $processFactory,
        private readonly TestFrameworkExtraOptionsFilter $testFrameworkExtraOptionsFilter,
        private readonly MemoryLimiter $memoryLimiter,
        private readonly VersionFactory $versionFactory,
        private readonly Filesystem $fileSystem,
    ) {
        $this->coverageChecker = $coverageCheckerFactory->create($this);
    }

    #[Override]
    public function checkRequirements(): void
    {
        // TODO: check supported version

        $this->coverageChecker->checkCoverageRequirements();

        if ($this->config->skipInitialTests) {
            $this->logger->logSkippingInitialTests();
            $this->coverageChecker->checkCoverageExists();
        }
    }

    /**
     * @throws InitialTestsFailed
     * @throws InvalidVersion
     * @throws UnexpectedValueException
     */
    #[Override]
    public function executeInitialRun(): InitialRunResults
    {
        $useJson = $this->getPhpUnitVersion()->supportsJsonOutput();
        $initialTestSuiteProcess = $this->initialTestsRunner->run(
            $this,
            $this->getExtraOptions(),
            explode(
                ' ',
                (string) $this->config->initialTestsPhpOptions,
            ),
            $this->config->skipCoverage,
            outputOnStderr: $useJson,
        );

        if (!$initialTestSuiteProcess->isSuccessful()) {
            throw InitialTestsFailed::fromProcess(
                $initialTestSuiteProcess,
                $this->getName(),
                'tests',
                $this->getInitialTestsFailRecommendations(
                    $initialTestSuiteProcess->getCommandLine(),
                ),
            );
        }

        $output = $initialTestSuiteProcess->getOutput();

        if ($useJson) {
            if (trim($output, " \t\r\n") !== '') {
                throw new UnexpectedValueException(
                    'Unexpected output on stdout during the initial PHPUnit run. '
                    . 'Infection needs stdout for PHPUnit JSON reports when testing mutants. '
                    . 'Remove direct writes to stdout from your bootstrap, extensions or tests, or redirect them to stderr.',
                );
            }

            $report = $this->fileSystem->readFile($this->initialJsonReport);

            if (!PHPUnitMutantDetectionStatusResolver::jsonTestsPass($report)) {
                throw new UnexpectedValueException('PHPUnit exited successfully but reported an unsuccessful test run.');
            }

            $output = $initialTestSuiteProcess->getErrorOutput();
        }

        $this->coverageChecker->checkCoverageHasBeenGenerated(
            $initialTestSuiteProcess->getCommandLine(),
            $output,
        );

        $memoryUsage = $this->getMemoryUsed($output);

        $results = new InitialRunResults(
            output: $output,
            memoryUsage: $memoryUsage === -1. ? null : $memoryUsage,
        );

        $this->memoryLimiter->recordInitialRunMemoryUsage($results->memoryUsage);

        return $results;
    }

    /**
     * @throws InvalidVersion
     */
    #[Override]
    public function test(Mutant $mutant): MutantProcessContainer
    {
        return $this->processFactory->create(
            $this,
            $mutant,
            $this->createDetectionStatusResolver(),
            $this->testFrameworkExtraOptionsFilter->filterForMutantProcess(
                $this->getExtraOptions(),
                $this->getInitialRunOnlyOptions(),
                $this->getPhpUnitVersion()->supportsJsonOutput()
                    ? ['--warn-when-php-is-not-configured-for-development', '--stderr']
                    : ['--warn-when-php-is-not-configured-for-development'],
            ),
        );
    }

    #[Override]
    public function hasJUnitReport(): bool
    {
        return true;
    }

    /**
     * Validates the original configuration when supported, then returns the initial run command.
     *
     * @param string[] $phpExtraArgs
     *
     * @throws InvalidPhpUnitConfiguration
     * @throws InvalidVersion
     * @throws UnexpectedValueException
     *
     * @return string[]
     */
    #[Override]
    public function getInitialTestRunCommandLine(
        string $extraOptions,
        array $phpExtraArgs,
        bool $skipCoverage,
    ): array {
        $this->validateConfigurationIfSupported($phpExtraArgs);

        $generatedOptions = [];

        if ($skipCoverage === false) {
            if ($this->getPhpUnitVersion()->supportsExcludingSourceFromCoverage()) {
                $generatedOptions[] = '--exclude-source-from-xml-coverage';
            }

            $generatedOptions[] = '--coverage-xml=' . $this->tmpDir . '/' . self::COVERAGE_DIR;
            $generatedOptions[] = '--log-junit=' . $this->jUnitFilePath; // escapeshellarg() is done up the stack in ArgumentsAndOptionsBuilder

            // PCOV may require an adjusted `pcov.directory` setting to include
            // all target source code in the coverage report.
            if ($this->pcovDirectoryProvider->shouldProvide()) {
                $phpExtraArgs[] = '-d';
                $phpExtraArgs[] = sprintf(
                    'pcov.directory=%s',
                    $this->pcovDirectoryProvider->getDirectory(),
                );
            }

            // turbocov does not collect any coverage unless `turbocov.collect_paths`
            // lists the target source code.
            if ($this->turbocovCollectPathsProvider->shouldProvide()) {
                $phpExtraArgs[] = '-d';
                $phpExtraArgs[] = sprintf(
                    'turbocov.collect_paths=%s',
                    $this->turbocovCollectPathsProvider->getCollectPaths(),
                );
            }
        }

        $arguments = $this->argumentsAndOptionsBuilder->buildForInitialTestsRun(
            $this->initialConfigBuilder->build($this->getPhpUnitVersion()),
            $extraOptions,
            $generatedOptions,
        );

        if ($this->getPhpUnitVersion()->supportsJsonOutput()) {
            foreach ($arguments as $argument) {
                if ($argument === '--json' || $argument === '--log-json' || str_starts_with($argument, '--log-json=')) {
                    throw new UnexpectedValueException('Remove --json and --log-json from the PHPUnit extra options. Infection manages JSON reporting.');
                }
            }

            $this->initialJsonReport = $this->fileSystem->tempnam($this->tmpDir, 'phpunit-', '.json');
            array_unshift($arguments, '--log-json=' . $this->initialJsonReport);

            if (!in_array('--stderr', $arguments, true)) {
                array_unshift($arguments, '--stderr');
            }
        }

        return $this->getCommandLine($phpExtraArgs, $arguments);
    }

    /**
     * @throws InvalidVersion
     */
    #[Override]
    public function getMutantCommandLine(
        array $coverageTests,
        string $mutatedFilePath,
        string $mutationHash,
        string $mutationOriginalFilePath,
        string $extraOptions,
    ): array {
        $arguments = $this->argumentsAndOptionsBuilder->buildForMutant(
            $this->mutationConfigBuilder->build(
                $coverageTests,
                $mutatedFilePath,
                $mutationHash,
                $mutationOriginalFilePath,
                $this->getPhpUnitVersion(),
            ),
            $extraOptions,
            $coverageTests,
            $this->getPhpUnitVersion(),
        );

        if ($this->getPhpUnitVersion()->supportsJsonOutput() && !in_array('--json', $arguments, true)) {
            array_unshift($arguments, '--json');
        }

        return $this->getCommandLine($this->memoryLimiter->getPhpExtraArguments(), $arguments);
    }

    /**
     * @throws InvalidVersion
     */
    #[Override]
    public function getVersion(): string
    {
        return $this->getPhpUnitVersion()->value;
    }

    /**
     * @throws InvalidVersion
     * @throws UnexpectedValueException
     */
    #[Override]
    public function testsPass(string $output): bool
    {
        return $this->createDetectionStatusResolver()->testsPass($output);
    }

    /**
     * @throws InvalidVersion
     * @throws UnexpectedValueException
     */
    #[Override]
    public function isSyntaxError(string $output): bool
    {
        return $this->createDetectionStatusResolver()->isSyntaxError($output);
    }

    #[Override]
    public function getName(): string
    {
        return 'PHPUnit';
    }

    /**
     * @throws InvalidVersion
     */
    #[Override]
    public function getInitialTestsFailRecommendations(string $commandLine): string
    {
        $recommendations = $this->createInitialTestsFailRecommendations($commandLine);

        if ($this->getPhpUnitVersion()->supportsExecutionOrderDefectsRandom()) {
            $recommendations = sprintf(
                "%s\n\n%s\n\n%s",
                "Infection runs the test suite in a RANDOM order. Make sure your tests do not have hidden dependencies.\n\n"
                . 'You can add these attributes to `phpunit.xml` to check it: <phpunit executionOrder="defects,random" resolveDependencies="true" ...',
                'If you don\'t want to let Infection run tests in a random order, set the `executionOrder` to some value, for example <phpunit executionOrder="default"',
                $this->createInitialTestsFailRecommendations($commandLine),
            );
        } elseif ($this->getPhpUnitVersion()->supportsExecutionOrder()) {
            $recommendations = sprintf(
                "%s\n\n%s\n\n%s",
                "Infection runs the test suite in a RANDOM order. Make sure your tests do not have hidden dependencies.\n\n"
                . 'You can add these attributes to `phpunit.xml` to check it: <phpunit executionOrder="random" resolveDependencies="true" ...',
                'If you don\'t want to let Infection run tests in a random order, set the `executionOrder` to some value, for example <phpunit executionOrder="default"',
                $this->createInitialTestsFailRecommendations($commandLine),
            );
        }

        return $recommendations;
    }

    /**
     * @throws InvalidVersion
     */
    private function createDetectionStatusResolver(): PHPUnitMutantDetectionStatusResolver
    {
        // DryRunProcess always emits a synthetic text result.
        return new PHPUnitMutantDetectionStatusResolver(
            !$this->config->isDryRun && $this->getPhpUnitVersion()->supportsJsonOutput(),
        );
    }

    /**
     * @throws InvalidVersion
     */
    private function getPhpUnitVersion(): Version
    {
        return $this->version ??= $this->versionFactory->detect();
    }

    private function getExtraOptions(): string
    {
        $testPaths = $this->config->classifiedPositionalArguments->testPaths;

        if ($testPaths === []) {
            return $this->config->testFrameworkExtraOptions;
        }

        // The extra options contain the same paths, but without the escaping that the parser of the raw arguments needs.
        // This is necessary because ConfigurationFactory::resolvePositionalArgumentsFilter() implodes the test paths indiscriminately.
        return implode(' ', array_map(TestFrameworkExtraArgs::escape(...), $testPaths));
    }

    /**
     * @return string[]
     */
    private function getInitialRunOnlyOptions(): array
    {
        return ['--configuration', '--filter', '--testsuite'];
    }

    private function getMemoryUsed(string $output): float
    {
        if (preg_match('/Memory: (\d+(?:\.\d+))\s*MB/', $output, $match) === 1) {
            Assert::keyExists($match, 1);

            return (float) $match[1];
        }

        return -1.;
    }

    /**
     * @param string[] $phpExtraArgs
     * @param string[] $testFrameworkArgs
     *
     * @return string[]
     */
    private function getCommandLine(array $phpExtraArgs, array $testFrameworkArgs): array
    {
        return $this->commandLineBuilder->build(
            $this->testFrameworkExecutable,
            $phpExtraArgs,
            $testFrameworkArgs,
        );
    }

    private function createInitialTestsFailRecommendations(string $commandLine): string
    {
        return sprintf('Check the executed command to identify the problem: %s', $commandLine);
    }

    /**
     * @param string[] $phpExtraArgs
     *
     * @throws InvalidPhpUnitConfiguration
     * @throws InvalidVersion
     */
    private function validateConfigurationIfSupported(array $phpExtraArgs): void
    {
        // PHPUnit 13.2 introduced validation against its bundled schema, without
        // resolving the schema URL declared in the configuration.
        // https://github.com/sebastianbergmann/phpunit/commit/e85b58eda9e750763f3b26fb416612d5931299aa
        if (!$this->getPhpUnitVersion()->supportsConfigurationValidation()) {
            return;
        }

        try {
            $this->shellCommandRunner->mustRun(
                $this->commandLineBuilder->build(
                    $this->testFrameworkExecutable,
                    $phpExtraArgs,
                    [
                        '--configuration',
                        $this->testFrameworkConfigPath,
                        '--validate-configuration',
                    ],
                ),
                timeout: self::CONFIGURATION_VALIDATION_TIMEOUT_IN_SECONDS,
            );
        } catch (SymfonyProcessRuntimeException $processFailed) {
            throw new InvalidPhpUnitConfiguration(
                sprintf(
                    'Could not validate the PHPUnit configuration file "%s".',
                    $this->testFrameworkConfigPath,
                ),
                (int) $processFailed->getCode(),
                previous: $processFailed,
            );
        }
    }
}
