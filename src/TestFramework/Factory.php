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

namespace Infection\TestFramework;

use function array_merge;
use function dirname;
use function implode;
use Infection\AbstractTestFramework\TestFrameworkAdapter;
use Infection\AbstractTestFramework\TestFrameworkAdapterFactory;
use Infection\Configuration\Configuration;
use Infection\Console\ConsoleOutput;
use Infection\FileSystem\FileSystem;
use Infection\FileSystem\Finder\StaticAnalysisToolExecutableFinder;
use Infection\FileSystem\Finder\TestFrameworkFinder;
use Infection\Framework\OperatingSystem;
use Infection\Process\Factory\MutantProcessContainerFactory;
use Infection\Source\Collector\SourceCollector;
use Infection\TestFramework\Common\InitialTestsRunner;
use Infection\TestFramework\Common\Process\DryRunAwareProcessFactory;
use Infection\TestFramework\Config\TestFrameworkConfigLocatorInterface;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use Infection\TestFramework\Contracts\TestFramework;
use Infection\TestFramework\Contracts\TestFrameworkFactory;
use Infection\TestFramework\Contracts\TestFrameworkLogger;
use Infection\TestFramework\Coverage\CoverageCheckerFactory;
use Infection\TestFramework\Logger\PsrLegacyTestFrameworkLogger;
use Infection\TestFramework\Mago\Adapter\MagoAdapterFactory;
use Infection\TestFramework\PHPStan\Adapter\PHPStanAdapterFactory;
use Infection\TestFramework\PhpUnit\Adapter\PhpUnitAdapterFactory;
use Infection\Testing\TestFramework\Debug\DebugCommandLine;
use Infection\Testing\TestFramework\Debug\DebugStaticAnalysisAdapter;
use Infection\Testing\TestFramework\Debug\DebugTestFrameworkAdapter;
use InvalidArgumentException;
use function is_a;
use Psr\Log\LoggerInterface;
use SplFileInfo;
use function sprintf;
use Symfony\Component\Process\PhpExecutableFinder;
use Webmozart\Assert\Assert;

/**
 * @internal
 */
final readonly class Factory
{
    // Both CLI options use `debug`, but they select different adapters.
    public const string DEBUG_STATIC_ANALYSIS = 'debug-static-analysis';

    private const string DEBUG_RUNTIME_SCRIPT = __DIR__ . '/../../resources/debug-runtime.php';

    /**
     * @param array<string, array<string, mixed>> $installedExtensions
     */
    public function __construct(
        private string $tmpDir,
        private string $projectDir,
        private TestFrameworkConfigLocatorInterface $configLocator,
        private TestFrameworkFinder $testFrameworkFinder,
        private string $jUnitFilePath,
        private Configuration $infectionConfig,
        private SourceCollector $sourceCollector,
        private array $installedExtensions,
        private ShellCommandRunner $shellCommandRunner,
        private FileSystem $fileSystem,
        private ConsoleOutput $consoleOutput,
        private TestFrameworkLogger $testFrameworkLogger,
        private LoggerInterface $logger,
        private CoverageCheckerFactory $coverageCheckerFactory,
        private MutantProcessContainerFactory $containerFactory,
        private TestFrameworkExtraOptionsFilter $extraOptionsFilter,
        private StaticAnalysisToolExecutableFinder $staticAnalysisExecutableFinder,
        private TestFrameworkConfigLocatorInterface $staticAnalysisConfigLocator,
    ) {
    }

    public function create(string $adapterName, bool $skipCoverage): TestFramework
    {
        $testFramework = $this->createTestFramework($adapterName, $skipCoverage);

        return $testFramework instanceof TestFramework
            ? $testFramework
            : new LegacyTestFrameworkBridge(
                $testFramework,
                $this->consoleOutput,
                $this->coverageCheckerFactory->create(
                    $testFramework->getName(),
                    $testFramework->hasJUnitReport(),
                ),
                new InitialTestsRunner($this->shellCommandRunner, $this->testFrameworkLogger),
                $this->infectionConfig,
                $this->containerFactory,
                $this->extraOptionsFilter,
                new PsrLegacyTestFrameworkLogger($this->logger),
            );
    }

    private function createTestFramework(string $adapterName, bool $skipCoverage): TestFramework|TestFrameworkAdapter
    {
        if ($adapterName === TestFrameworkTypes::DEBUG) {
            return new DebugTestFrameworkAdapter(
                self::DEBUG_RUNTIME_SCRIPT,
                $this->infectionConfig->debugTestFrameworkLogFile,
                new DebugCommandLine(new PhpExecutableFinder()),
            );
        }

        if ($adapterName === self::DEBUG_STATIC_ANALYSIS) {
            return new DebugStaticAnalysisAdapter(
                new DryRunAwareProcessFactory($this->infectionConfig->isDryRun),
                self::DEBUG_RUNTIME_SCRIPT,
                $this->infectionConfig->debugTestFrameworkLogFile,
                $this->infectionConfig->processTimeout,
                new DebugCommandLine(new PhpExecutableFinder()),
                new InitialTestsRunner($this->shellCommandRunner, $this->testFrameworkLogger),
            );
        }

        $availableTestFrameworks = [TestFrameworkTypes::DEBUG, self::DEBUG_STATIC_ANALYSIS];

        $installedExtensions = array_merge(
            [
                ['extra' => ['class' => PhpUnitAdapterFactory::class]],
                ['extra' => ['class' => PHPStanAdapterFactory::class]],
                ['extra' => ['class' => MagoAdapterFactory::class]],
            ],
            $this->installedExtensions,
        );

        foreach ($installedExtensions as $installedExtension) {
            $factory = $installedExtension['extra']['class'];

            Assert::classExists($factory);

            if (
                !is_a($factory, TestFrameworkFactory::class, true)
                && !is_a($factory, TestFrameworkAdapterFactory::class, true)
            ) {
                continue;
            }

            $availableTestFrameworks[] = $factory::getAdapterName();

            if ($adapterName === $factory::getAdapterName()) {
                $configuration = $this->infectionConfig;
                $executableName = $factory::getExecutableName();
                $isPhpUnit = $factory === PhpUnitAdapterFactory::class;
                $isStaticAnalysis = $factory === PHPStanAdapterFactory::class || $factory === MagoAdapterFactory::class;
                $configLocator = $isStaticAnalysis
                    ? $this->staticAnalysisConfigLocator
                    : $this->configLocator;
                $executableFinder = $isStaticAnalysis
                    ? $this->staticAnalysisExecutableFinder
                    : $this->testFrameworkFinder;
                $configPath = $configLocator->locate($factory::getAdapterName());
                $customPath = match ($factory) {
                    PhpUnitAdapterFactory::class => (string) $configuration->phpUnit->customPath,
                    PHPStanAdapterFactory::class => (string) $configuration->phpStan->customPath,
                    MagoAdapterFactory::class => (string) $configuration->mago->customPath,
                    default => '',
                };
                $configDir = $isPhpUnit ? (string) $configuration->phpUnit->configDir : null;

                return is_a($factory, TestFrameworkFactory::class, true)
                    ? $factory::create(
                        $executableFinder->find(
                            $executableName,
                            $customPath,
                        ),
                        $this->tmpDir,
                        $configPath,
                        $configDir,
                        $this->jUnitFilePath,
                        $this->projectDir,
                        $configuration->source->directories,
                        $skipCoverage,
                        $configuration->executeOnlyCoveringTestCases,
                        $isStaticAnalysis
                            ? []
                            : $this->getFilteredSourceFilesToMutate(),
                        $configuration->mapSourceClassToTestStrategy,
                        $this->shellCommandRunner,
                        dirname($configuration->configurationPathname),
                        OperatingSystem::isWindows(),
                        $this->fileSystem,
                        $this->testFrameworkLogger,
                        $this->logger,
                        $this->coverageCheckerFactory,
                        $configuration,
                        $this->containerFactory,
                        $this->extraOptionsFilter,
                    )
                    : $factory::create(
                        $executableFinder->find($executableName),
                        $this->tmpDir,
                        $configPath,
                        null,
                        $this->jUnitFilePath,
                        $this->projectDir,
                        $configuration->source->directories,
                        $skipCoverage,
                    );
            }
        }

        // @phpstan-ignore infection.invalidArgumentException (Keep the fallback after the adapter-specific returns.)
        throw new InvalidArgumentException(sprintf(
            'Invalid name of test framework "%s". Available names are: %s',
            $adapterName,
            implode(', ', $availableTestFrameworks),
        ));
    }

    /**
     * Get only those source files that will be mutated. If the source is filtered by the user,
     * we do not need to execute the initial test run against all the sources, only the necessary
     * subset.
     *
     * @return SplFileInfo[]
     */
    private function getFilteredSourceFilesToMutate(): array
    {
        return !$this->infectionConfig->sourceFilter->filtersFiles()
            ? []
            : $this->sourceCollector->collect();
    }
}
