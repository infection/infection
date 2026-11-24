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
use function array_values;
use Infection\CannotBeInstantiated;
use Infection\Config\ValueProvider\PCOVDirectoryProvider;
use Infection\Configuration\Configuration;
use Infection\Process\Factory\MutantProcessContainerFactory;
use Infection\TestFramework\Common\CommandLineBuilder;
use Infection\TestFramework\Common\InitialTestsRunner;
use Infection\TestFramework\Common\Process\DryRunAwareProcessFactory;
use Infection\TestFramework\Common\VersionParser;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use Infection\TestFramework\Contracts\TestFramework;
use Infection\TestFramework\Contracts\TestFrameworkFactory;
use Infection\TestFramework\Contracts\TestFrameworkLogger;
use Infection\TestFramework\Coverage\CoverageCheckerFactory;
use Infection\TestFramework\PhpUnit\CommandLine\ArgumentsAndOptionsBuilder;
use Infection\TestFramework\PhpUnit\CommandLine\MutantCommandLineBuilder;
use Infection\TestFramework\PhpUnit\Config\Builder\InitialConfigBuilder;
use Infection\TestFramework\PhpUnit\Config\Builder\MutationConfigBuilder;
use Infection\TestFramework\PhpUnit\Config\Path\PathReplacer;
use Infection\TestFramework\PhpUnit\Config\XmlConfigurationManipulator;
use Infection\TestFramework\PhpUnit\Config\XmlConfigurationVersionProvider;
use Infection\TestFramework\PhpUnit\Log\PsrPhpUnitLogger;
use Infection\TestFramework\PhpUnit\MemoryLimiter;
use Infection\TestFramework\PhpUnit\MemoryLimiterEnvironment;
use Infection\TestFramework\TestFrameworkExtraOptionsFilter;
use Infection\TestFramework\Tracing\TestRunOrderResolver;
use Override;
use Psr\Log\LoggerInterface;
use SplFileInfo;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\PhpExecutableFinder;
use Webmozart\Assert\Assert;

/**
 * @internal
 */
final class PhpUnitAdapterFactory implements TestFrameworkFactory
{
    use CannotBeInstantiated;

    private const string ADAPTER_NAME = 'PHPUnit';

    #[Override]
    public static function create(
        string $testFrameworkExecutable,
        string $tmpDir,
        string $testFrameworkConfigPath,
        ?string $testFrameworkConfigDir,
        string $jUnitFilePath,
        string $projectDir,
        array $sourceDirectories,
        bool $skipCoverage,
        bool $executeOnlyCoveringTestCases,
        array $filteredSourceFilesToMutate,
        ?string $mapSourceClassToTestStrategy,
        ShellCommandRunner $shellCommandRunner,
        string $sourceDirectoryBasePath,
        bool $useWindowsFilterLimit,
        Filesystem $fileSystem,
        TestFrameworkLogger $testFrameworkLogger,
        LoggerInterface $logger,
        CoverageCheckerFactory $coverageCheckerFactory,
        Configuration $configuration,
        TestFrameworkExtraOptionsFilter $testFrameworkExtraOptionsFilter,
    ): TestFramework {
        Assert::string($testFrameworkConfigDir, 'Config dir is not allowed to be `null` for the adapter');
        Assert::notEmpty(
            $sourceDirectories,
            'The source directories cannot be empty. This indicates that an invalid configuration reached the test framework adapter factory.',
        );

        $testFrameworkConfigContent = $fileSystem->readFile($testFrameworkConfigPath);

        $configManipulator = new XmlConfigurationManipulator(
            new PathReplacer($fileSystem, $testFrameworkConfigDir),
            $testFrameworkConfigDir,
        );

        $processFactory = new DryRunAwareProcessFactory($configuration->isDryRun);

        $commandLineBuilder = new CommandLineBuilder(new PhpExecutableFinder());
        $memoryLimiter = new MemoryLimiter(new MemoryLimiterEnvironment());
        $argumentsAndOptionsBuilder = new ArgumentsAndOptionsBuilder(
            $executeOnlyCoveringTestCases,
            $filteredSourceFilesToMutate,
            $mapSourceClassToTestStrategy,
            $useWindowsFilterLimit,
        );
        $mutantProcessFactory = new MutantProcessContainerFactory($configuration->processTimeout, $processFactory);
        $mutantCommandLineBuilder = new MutantCommandLineBuilder(
            $testFrameworkExecutable,
            $commandLineBuilder,
            new MutationConfigBuilder(
                $tmpDir,
                $testFrameworkConfigContent,
                $configManipulator,
                $projectDir,
                new TestRunOrderResolver(),
                $fileSystem,
            ),
            $argumentsAndOptionsBuilder,
            $memoryLimiter,
        );

        return new PhpUnitAdapter(
            self::ADAPTER_NAME,
            $testFrameworkExecutable,
            $tmpDir,
            $jUnitFilePath,
            new PCOVDirectoryProvider(
                array_values($sourceDirectories),
            ),
            TurbocovCollectPathsProvider::create(
                $sourceDirectories,
                $configuration->initialTestsPhpOptions,
            ),
            new InitialConfigBuilder(
                $tmpDir,
                $testFrameworkConfigContent,
                $configManipulator,
                new XmlConfigurationVersionProvider(),
                $fileSystem,
                $sourceDirectories,
                array_map(
                    static function (SplFileInfo $fileInfo): string {
                        $realPath = $fileInfo->getRealPath();

                        Assert::string($realPath, 'The filtered source file must have a real path.');

                        return $realPath;
                    },
                    $filteredSourceFilesToMutate,
                ),
            ),
            $argumentsAndOptionsBuilder,
            $shellCommandRunner,
            new VersionParser(self::ADAPTER_NAME),
            $commandLineBuilder,
            $testFrameworkConfigPath,
            new PsrPhpUnitLogger($logger),
            $coverageCheckerFactory,
            new InitialTestsRunner($shellCommandRunner, $testFrameworkLogger),
            $configuration,
            $mutantProcessFactory,
            $mutantCommandLineBuilder,
            $testFrameworkExtraOptionsFilter,
            $memoryLimiter,
        );
    }

    #[Override]
    public static function getAdapterName(): string
    {
        return 'phpunit';
    }

    #[Override]
    public static function getExecutableName(): string
    {
        return 'phpunit';
    }
}
