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

namespace Infection\Command\InitialTest;

use Infection\Command\BaseCommand;
use Infection\Command\InitialTest\Option\InitialTestsPhpOptionsOption;
use Infection\Command\Option\ConfigurationOption;
use Infection\Command\Option\DebugOption;
use Infection\Command\Option\PathsArgument;
use Infection\Command\Option\SourceFilterOptions;
use Infection\Command\Option\TestFrameworkExtraArgsOption;
use Infection\Command\Option\TestFrameworkOption;
use Infection\Configuration\Configuration;
use Infection\Console\IO;
use Infection\Event\Events\ArtefactCollection\InitialTestExecution\InitialTestSuiteWasFinished;
use Infection\Event\Events\ArtefactCollection\InitialTestExecution\InitialTestSuiteWasFinishedSubscriber;
use Infection\Logger\Console\ConsoleLogger;
use Override;
use function sprintf;
use Webmozart\Assert\Assert;

/**
 * @internal
 */
final class InitialTestRunCommand extends BaseCommand
{
    private const string NAME = 'initial-test:run';

    public function __construct()
    {
        parent::__construct(self::NAME);
    }

    #[Override]
    protected function configure(): void
    {
        $this->setDescription(
            'Executes the initial test run as orchestrated by Infection with the debug mode enabled by default.',
        );

        ConfigurationOption::addOption($this);
        PathsArgument::addArgument($this);
        SourceFilterOptions::addOption($this);
        InitialTestsPhpOptionsOption::addOption($this);
        TestFrameworkOption::addOption($this);
        TestFrameworkExtraArgsOption::addOption($this);
        DebugOption::addOption($this, default: true);
    }

    #[Override]
    protected function executeCommand(IO $io): bool
    {
        $logger = new ConsoleLogger($io);

        $container = $this->getApplication()->getContainer()->withValues(
            logger: $logger,
            output: $io->getOutput(),
            configFile: ConfigurationOption::get($io),
            debug: DebugOption::get($io),
            initialTestsPhpOptions: InitialTestsPhpOptionsOption::get($io),
            testFramework: TestFrameworkOption::get($io),
            testFrameworkExtraArgs: TestFrameworkExtraArgsOption::get($io),
            sourceFilter: SourceFilterOptions::get(
                $io,
                PathsArgument::get($io),
            ),
        );

        self::assertNoSymbolSelectors($container->getConfiguration());

        // TODO: this is not very elegant but done this way for now to keep the same behaviour
        //   as we migrate to the new test framework API.
        $container->getEventDispatcher()->addSubscriber(
            new readonly class($io) implements InitialTestSuiteWasFinishedSubscriber {
                public function __construct(
                    private IO $io,
                ) {
                }

                #[Override]
                public function onInitialTestSuiteWasFinished(InitialTestSuiteWasFinished $event): void
                {
                    $this->io->writeln([
                        'Command executed:',
                        $event->commandLine,
                    ]);
                }
            },
        );
        $container->getSubscriberRegisterer()->registerSubscribers();

        $container->getCombinedTestFramework()->executeInitialRun();

        $io->newLine();
        $io->success('Initial test run successfully executed.');

        return true;
    }

    private static function assertNoSymbolSelectors(Configuration $configuration): void
    {
        if (
            $configuration->sourceFilter->filtersFiles()
            || $configuration->classifiedPositionalArguments->testPaths !== []
        ) {
            return;
        }

        Assert::isEmpty(
            $configuration->sourceFilter->symbolSelectors,
            sprintf(
                'Source symbol selectors have no effect on the initial test run and cannot be used on their own with %s. They are accepted alongside source or test paths so the same arguments can be reused from the run command.',
                self::NAME,
            ),
        );
    }
}
