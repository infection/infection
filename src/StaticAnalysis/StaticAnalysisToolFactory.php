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

namespace Infection\StaticAnalysis;

use function implode;
use Infection\Configuration\Configuration;
use Infection\Event\EventDispatcher\EventDispatcher;
use Infection\FileSystem\FileSystem;
use Infection\FileSystem\Finder\StaticAnalysisToolExecutableFinder;
use Infection\Process\Runner\InitialStaticAnalysisRunner;
use Infection\TestFramework\Common\Process\DryRunAwareProcessFactory;
use Infection\TestFramework\Config\TestFrameworkConfigLocatorInterface;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use Infection\TestFramework\Contracts\StaticAnalysisTestFramework;
use Infection\TestFramework\LegacyStaticAnalysisBridge;
use Infection\TestFramework\Mago\Adapter\MagoAdapterFactory;
use Infection\TestFramework\NullStaticAnalysisTestFramework;
use Infection\TestFramework\PHPStan\Adapter\PHPStanAdapterFactory;
use Infection\TestFramework\Psalm\Adapter\PsalmAdapterFactory;
use Infection\Testing\TestFramework\Debug\DebugCommandLine;
use Infection\Testing\TestFramework\Debug\DebugStaticAnalysisAdapter;
use InvalidArgumentException;
use function sprintf;
use Symfony\Component\Process\PhpExecutableFinder;

/**
 * @internal
 */
final readonly class StaticAnalysisToolFactory
{
    private const string DEBUG_RUNTIME_SCRIPT = __DIR__ . '/../../resources/debug-runtime.php';

    public function __construct(
        private Configuration $infectionConfig,
        private StaticAnalysisToolExecutableFinder $staticAnalysisToolExecutableFiner,
        private TestFrameworkConfigLocatorInterface $staticAnalysisConfigLocator,
        private ShellCommandRunner $shellCommandRunner,
        private PhpExecutableFinder $phpExecutableFinder,
        private FileSystem $fileSystem,
        private EventDispatcher $eventDispatcher,
    ) {
    }

    public function create(?string $adapterName, float $timeout): StaticAnalysisTestFramework
    {
        if ($adapterName === null) {
            return new NullStaticAnalysisTestFramework();
        }

        $adapter = $this->createAdapter($adapterName, $timeout);

        return new LegacyStaticAnalysisBridge(
            new InitialStaticAnalysisRunner(
                $this->shellCommandRunner,
                $this->eventDispatcher,
                $adapter,
            ),
            $adapter,
        );
    }

    private function createAdapter(string $adapterName, float $timeout): StaticAnalysisToolAdapter
    {
        $processFactory = new DryRunAwareProcessFactory($this->infectionConfig->isDryRun);

        if ($adapterName === StaticAnalysisToolTypes::DEBUG) {
            return new DebugStaticAnalysisAdapter(
                $processFactory,
                self::DEBUG_RUNTIME_SCRIPT,
                $this->infectionConfig->debugTestFrameworkLogFile,
                $timeout,
                new DebugCommandLine($this->phpExecutableFinder),
            );
        }

        if ($adapterName === StaticAnalysisToolTypes::PHPSTAN) {
            $phpStanConfigPath = $this->staticAnalysisConfigLocator->locate(StaticAnalysisToolTypes::PHPSTAN);

            return PHPStanAdapterFactory::create(
                $processFactory,
                $phpStanConfigPath,
                $this->staticAnalysisToolExecutableFiner->find(
                    StaticAnalysisToolTypes::PHPSTAN,
                    (string) $this->infectionConfig->phpStan->customPath,
                ),
                $timeout,
                $this->infectionConfig->tmpDir,
                $this->infectionConfig->getStaticAnalysisToolOptions(),
                $this->shellCommandRunner,
                $this->fileSystem,
            );
        }

        if ($adapterName === StaticAnalysisToolTypes::MAGO) {
            $magoConfigPath = $this->staticAnalysisConfigLocator->locate(StaticAnalysisToolTypes::MAGO);

            return MagoAdapterFactory::create(
                $processFactory,
                $magoConfigPath,
                $this->staticAnalysisToolExecutableFiner->find(
                    StaticAnalysisToolTypes::MAGO,
                    (string) $this->infectionConfig->mago->customPath,
                ),
                $timeout,
                $this->infectionConfig->tmpDir,
                $this->infectionConfig->getStaticAnalysisToolOptions(),
                $this->shellCommandRunner,
            );
        }

        if ($adapterName === StaticAnalysisToolTypes::PSALM) {
            $psalmConfigPath = $this->staticAnalysisConfigLocator->locate(
                StaticAnalysisToolTypes::PSALM,
                $this->infectionConfig->psalm->configDir,
            );

            return PsalmAdapterFactory::create(
                $processFactory,
                $psalmConfigPath,
                $this->staticAnalysisToolExecutableFiner->find(
                    StaticAnalysisToolTypes::PSALM,
                    (string) $this->infectionConfig->psalm->customPath,
                ),
                $timeout,
                $this->infectionConfig->tmpDir,
                $this->infectionConfig->getStaticAnalysisToolOptions(),
                $this->shellCommandRunner,
            );
        }

        $availableTestFrameworks = [
            StaticAnalysisToolTypes::PHPSTAN,
            StaticAnalysisToolTypes::MAGO,
            StaticAnalysisToolTypes::PSALM,
            StaticAnalysisToolTypes::DEBUG,
        ];

        // @phpstan-ignore infection.invalidArgumentException (Keep the fallback after the adapter-specific returns.)
        throw new InvalidArgumentException(sprintf(
            'Invalid name of static analysis tool "%s". Available names are: %s',
            $adapterName,
            implode(', ', $availableTestFrameworks),
        ));
    }
}
