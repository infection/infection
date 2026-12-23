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

namespace Infection\Command;

use function array_column;
use function extension_loaded;
use function implode;
use Infection\Command\InitialTest\Option\InitialTestsPhpOptionsOption;
use Infection\Command\Option\ConfigurationOption;
use Infection\Command\Option\DebugOption;
use Infection\Command\Option\MapSourceClassToTestOption;
use Infection\Command\Option\PathsArgument;
use Infection\Command\Option\SourceFilterOptions;
use Infection\Command\Option\TestFrameworkExtraArgsOption;
use Infection\Command\Option\TestFrameworkOption;
use Infection\Command\Option\TestFrameworkOptionsOption;
use Infection\Command\Option\ThreadsOption;
use Infection\Configuration\Schema\SchemaConfigurationLoader;
use Infection\Console\ConsoleOutput;
use Infection\Console\Input\MsiParser;
use Infection\Console\IO;
use Infection\Console\LogVerbosity;
use Infection\Console\XdebugHandler;
use Infection\Container\Container;
use Infection\Event\Events\Application\ApplicationExecutionWasStarted;
use Infection\FileSystem\Locator\FileNotFound;
use Infection\FileSystem\Locator\FileOrDirectoryNotFound;
use Infection\FileSystem\Locator\Locator;
use Infection\Logger\Console\ConsoleLogger;
use Infection\Logger\MutationAnalysis\MutationAnalysisLoggerName;
use Infection\Metrics\MaxEscapedMutantsReached;
use Infection\Metrics\MaxTimeoutCountReached;
use Infection\Metrics\MinMsiCheckFailed;
use Infection\Source\Exception\NoSourceFound;
use Infection\StaticAnalysis\StaticAnalysisToolTypes;
use Infection\TestFramework\AdapterInstaller;
use Infection\TestFramework\Contracts\Throwable\InitialTestsFailed;
use Infection\TestFramework\TestFrameworkTypes;
use Override;
use const PHP_SAPI;
use Psr\Log\LoggerInterface;
use function sprintf;
use function str_replace;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Process\Exception\ExceptionInterface as ProcessException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use function trim;
use Webmozart\Assert\Assert;

/**
 * @internal
 */
#[AsCommand(name: 'run', description: 'Runs the mutation testing.')]
final class RunCommand extends BaseCommand
{
    public const string OPTION_DOTS_PER_ROW = 'dots-per-row';

    public const string OPTION_LOGGER_GITHUB = 'logger-github';

    public const string OPTION_SHOW_MUTATIONS = 'show-mutations';

    public const string OPTION_IGNORE_MSI_WITH_NO_MUTATIONS = 'ignore-msi-with-no-mutations';

    /**
     * Sentinel value for VALUE_OPTIONAL options to distinguish "not provided" from "provided
     * without value"
     */
    public const bool OPTION_VALUE_NOT_PROVIDED = false;

    public const string OPTION_LOGGER_SUMMARY_JSON = 'logger-summary-json';

    public const string OPTION_WITH_TIMEOUTS = 'with-timeouts';

    public const string OPTION_MAX_TIMEOUTS = 'max-timeouts';

    public const string OPTION_STOP_ON_ESCAPES = 'stop-on-escapes';

    public const string OPTION_STOP_ON_ESCAPE = 'stop-on-escape';

    public const string OPTION_MUTANT_ID = 'id';

    private const string OPTION_STATIC_ANALYSIS_TOOL = 'static-analysis-tool';

    private const string OPTION_STATIC_ANALYSIS_TOOL_OPTIONS = 'static-analysis-tool-options';

    private const string OPTION_WITH_UNCOVERED = 'with-uncovered';

    private const string OPTION_NO_PROGRESS = 'no-progress';

    private const string OPTION_FORCE_PROGRESS = 'force-progress';

    private const string OPTION_COVERAGE = 'coverage';

    private const string OPTION_MUTATORS = 'mutators';

    private const string OPTION_FORMATTER = 'formatter';

    private const string OPTION_LOGGER_GITLAB = 'logger-gitlab';

    // TODO: to rename to projectDirectory?
    private const string OPTION_LOGGER_PROJECT_ROOT_DIRECTORY = 'logger-project-root-directory';

    private const string OPTION_LOGGER_HTML = 'logger-html';

    private const string OPTION_LOGGER_TEXT = 'logger-text';

    private const string OPTION_LOGGER_JSON = 'logger-json';

    private const string OPTION_USE_NOOP_MUTATORS = 'noop';

    private const string OPTION_EXECUTE_ONLY_COVERING_TEST_CASES = 'only-covering-test-cases';

    private const string OPTION_MIN_MSI = 'min-msi';

    private const string OPTION_MIN_COVERED_MSI = 'min-covered-msi';

    private const string OPTION_LOG_VERBOSITY = 'log-verbosity';

    private const string OPTION_SKIP_INITIAL_TESTS = 'skip-initial-tests';

    private const string OPTION_DRY_RUN = 'dry-run';

    private const string OPTION_TEAMCITY = 'teamcity';

    #[Override]
    protected function configure(): void
    {
        PathsArgument::addArgument(
            $this,
            description: <<<'HELP'
                Source and test paths, e.g. `src/A.php src/B.php tests/ATest.php`.
                Existing paths inside the configured source directories select source files; other existing paths select tests.

                Source code can also be selected by class or method, e.g. 'App\Differ', 'Differ::diff' or 'Differ::diff::32'. Line numbers are counted from the start of the source file.
                Existing paths take precedence over symbol selectors.
                An unresolved bare name such as `Differ` selects classes named Differ in files whose paths contain Differ.
                `Differ/` selects paths only, 'Differ\' selects classes under that namespace prefix and '\Differ' selects the global class. Quotes preserve backslashes in shell arguments.
                HELP,
        );

        TestFrameworkOption::addOption($this)
            ->addOption(
                self::OPTION_STATIC_ANALYSIS_TOOL,
                null,
                InputOption::VALUE_REQUIRED,
                sprintf(
                    'Name of the Static Analysis tool to use ("%s")',
                    implode('", "', StaticAnalysisToolTypes::getTypes()),
                ),
                Container::DEFAULT_STATIC_ANALYSIS_TOOL,
            )
        ;

        TestFrameworkExtraArgsOption::addOption($this);
        TestFrameworkOptionsOption::addOption($this);

        $this
            ->addOption(
                self::OPTION_STATIC_ANALYSIS_TOOL_OPTIONS,
                null,
                InputOption::VALUE_REQUIRED,
                'Options to be passed to the static analysis tool',
                Container::DEFAULT_STATIC_ANALYSIS_TOOL_OPTIONS,
            )
        ;

        ThreadsOption::addOption($this)
            ->addOption(
                self::OPTION_DOTS_PER_ROW,
                null,
                InputOption::VALUE_REQUIRED,
                'Maximum number of dots per row in the dot progress formatter (default 50). Use "max" to fill the available width.',
                Container::DEFAULT_DOTS_PER_ROW,
            )
            ->addOption(
                self::OPTION_WITH_UNCOVERED,
                null,
                InputOption::VALUE_NONE,
                'Allow mutation of code not covered by tests.',
            )
            ->addOption(
                self::OPTION_SHOW_MUTATIONS,
                's',
                InputOption::VALUE_OPTIONAL,
                'Number of maximum escaped (and non-covered in verbose mode) mutations shown to the console. Use "max" to show all.',
                Container::DEFAULT_SHOW_MUTATIONS,
            )
            ->addOption(
                self::OPTION_NO_PROGRESS,
                null,
                InputOption::VALUE_NONE,
                'Do not output progress bars and mutation count during progress. Automatically enabled if a CI is detected',
            )
            ->addOption(
                self::OPTION_FORCE_PROGRESS,
                null,
                InputOption::VALUE_NONE,
                'Output progress bars and mutation count during progress even if a CI is detected',
            )
        ;

        ConfigurationOption::addOption($this)
            ->addOption(
                self::OPTION_COVERAGE,
                null,
                InputOption::VALUE_REQUIRED,
                'Path to existing coverage directory',
                Container::DEFAULT_EXISTING_COVERAGE_PATH,
            )
            ->addOption(
                self::OPTION_MUTATORS,
                null,
                InputOption::VALUE_REQUIRED,
                sprintf('Specify particular mutators, e.g. <comment>"--%s=Plus,PublicVisibility"</comment>', self::OPTION_MUTATORS),
                Container::DEFAULT_MUTATORS_INPUT,
            )
        ;

        SourceFilterOptions::addOption($this)
            ->addOption(
                self::OPTION_FORMATTER,
                null,
                InputOption::VALUE_REQUIRED,
                sprintf(
                    'Name of the formatter to use (%s)',
                    MutationAnalysisLoggerName::quotedCommaSeparatedList(),
                ),
                Container::DEFAULT_FORMATTER_NAME->value,
            )
            ->addOption(
                self::OPTION_LOGGER_GITHUB,
                null,
                InputOption::VALUE_OPTIONAL,
                'Log escaped Mutants as GitHub Annotations (automatically detected on Github Actions itself, use <comment>true</comment> to force-enable or <comment>false</comment> to force-disable it).',
                false,
            )
            ->addOption(
                self::OPTION_MUTANT_ID,
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Run only one Mutant by its ID. Repeat the option to run several Mutants. If source code is changed, can be invalidated. Pass all previous options with this one.',
                Container::DEFAULT_MUTANT_IDS,
            )
        ;

        MapSourceClassToTestOption::addOption($this)
            ->addOption(
                self::OPTION_LOGGER_GITLAB,
                null,
                InputOption::VALUE_OPTIONAL,
                'Path to log escaped Mutants in the GitLab (Code Climate) JSON format.',
            )
            ->addOption(
                self::OPTION_LOGGER_PROJECT_ROOT_DIRECTORY,
                null,
                InputOption::VALUE_REQUIRED,
                'Custom path to project root directory used on the log report generation (auto-detected if not set).',
            )
            ->addOption(
                self::OPTION_LOGGER_HTML,
                null,
                InputOption::VALUE_REQUIRED,
                'Path to HTML report file, similar to PHPUnit HTML report.',
            )
            ->addOption(
                self::OPTION_LOGGER_TEXT,
                null,
                InputOption::VALUE_REQUIRED,
                'Path to text report file.',
            )
            ->addOption(
                self::OPTION_LOGGER_JSON,
                null,
                InputOption::VALUE_REQUIRED,
                'Path to JSON report file, with all mutants, source and mutated code, and test framework output.',
            )
            ->addOption(
                self::OPTION_LOGGER_SUMMARY_JSON,
                null,
                InputOption::VALUE_REQUIRED,
                'Path to summary JSON report file (statistics only, no mutation details).',
            )
            ->addOption(
                self::OPTION_USE_NOOP_MUTATORS,
                null,
                InputOption::VALUE_NONE,
                'Use noop mutators that do not change AST. For debugging purposes.',
            )
            ->addOption(
                self::OPTION_EXECUTE_ONLY_COVERING_TEST_CASES,
                null,
                InputOption::VALUE_NONE,
                'Execute only those test cases that cover mutated line, not the whole file with covering test cases. Can dramatically speed up Mutation Testing for slow test suites. For PHPUnit, it uses <comment>"--filter"</comment> option',
            )
            ->addOption(
                self::OPTION_MIN_MSI,
                null,
                InputOption::VALUE_REQUIRED,
                'Minimum Mutation Score Indicator (MSI) percentage value',
                Container::DEFAULT_MIN_MSI,
            )
            ->addOption(
                self::OPTION_MIN_COVERED_MSI,
                null,
                InputOption::VALUE_REQUIRED,
                'Minimum Covered Code Mutation Score Indicator (MSI) percentage value',
                Container::DEFAULT_MIN_COVERED_MSI,
            )
            ->addOption(
                self::OPTION_WITH_TIMEOUTS,
                null,
                InputOption::VALUE_NONE,
                'Treat timed out mutants as escaped (affects MSI calculation)',
            )
            ->addOption(
                self::OPTION_MAX_TIMEOUTS,
                null,
                InputOption::VALUE_REQUIRED,
                'Maximum allowed timeouts. Build fails if exceeded',
                Container::DEFAULT_MAX_TIMEOUTS,
            )
            ->addOption(
                self::OPTION_STOP_ON_ESCAPES,
                null,
                InputOption::VALUE_REQUIRED,
                'Stop the mutation testing once the given number of mutants escaped',
                Container::DEFAULT_MAX_ESCAPED_MUTANTS,
            )
            ->addOption(
                self::OPTION_STOP_ON_ESCAPE,
                null,
                InputOption::VALUE_NONE,
                'Stop the mutation testing once a mutant escaped. Same as "--stop-on-escapes=1"',
            )
            ->addOption(
                self::OPTION_LOG_VERBOSITY,
                null,
                InputOption::VALUE_REQUIRED,
                '"all" - full logs format, "default" - short logs format, "none" - no logs',
                Container::DEFAULT_LOG_VERBOSITY,
            )
        ;

        InitialTestsPhpOptionsOption::addOption($this)
            ->addOption(
                self::OPTION_SKIP_INITIAL_TESTS,
                null,
                InputOption::VALUE_NONE,
                sprintf('Skips the initial test runs. Requires the coverage to be provided via the <comment>"--%s"</comment> option', self::OPTION_COVERAGE),
            )
            ->addOption(
                self::OPTION_IGNORE_MSI_WITH_NO_MUTATIONS,
                null,
                InputOption::VALUE_OPTIONAL,
                'Ignore MSI violations with zero mutations',
                self::OPTION_VALUE_NOT_PROVIDED,
            )
        ;

        DebugOption::addOption($this);

        $this
            ->addOption(
                self::OPTION_DRY_RUN,
                null,
                InputOption::VALUE_NONE,
                'Runs mutation testing and does not run killer processes.',
            )
            ->addOption(
                self::OPTION_TEAMCITY,
                null,
                InputOption::VALUE_NONE,
                'Changes the progress output to Teamcity.',
            )
        ;
    }

    #[Override]
    protected function executeCommand(IO $io): bool
    {
        $logger = new ConsoleLogger($io);

        // Currently, the configuration is mandatory, hence there is no way to
        // say "do not use a config". If this becomes possible in the future,
        // though, it will likely be a `--no-config` option rather than relying
        // on this value to be set to an empty string.
        $configFile = ConfigurationOption::get($io);

        $container = $this->createContainer($configFile, $io, $logger);
        $consoleOutput = $container->getConsoleOutput();

        try {
            $this->startUp($container, $configFile, $consoleOutput, $logger, $io);

            $engine = $container->getEngine();

            $engine->execute();

            return true;
        } catch (NoSourceFound $noSourceFoundException) {
            if ($noSourceFoundException->isSourceFiltered) {
                $io->success($noSourceFoundException->getMessage());

                return true;
            }

            throw $noSourceFoundException->appendHint(
                sprintf(
                    'To list the source files matching your configuration, use the "%s" command.',
                    ListSourcesCommand::NAME,
                ),
            );
        } catch (InitialTestsFailed|MinMsiCheckFailed|MaxTimeoutCountReached $exception) {
            // TODO: we can move that in a dedicated logger later and handle those cases in the
            // Engine instead
            $io->error($exception->getMessage());

            return false;
        } catch (MaxEscapedMutantsReached $exception) {
            $io->warning($exception->getMessage());

            return false;
        }
    }

    /**
     * @param non-empty-string|null $configFile
     */
    private function createContainer(
        ?string $configFile,
        IO $io,
        LoggerInterface $logger,
    ): Container {
        $input = $io->getInput();
        $commandHelper = new RunCommandHelper($input);

        /** @var string|null $minMsi */
        $minMsi = $input->getOption(self::OPTION_MIN_MSI);
        /** @var string|null $minCoveredMsi */
        $minCoveredMsi = $input->getOption(self::OPTION_MIN_COVERED_MSI);

        $msiPrecision = MsiParser::detectPrecision($minMsi, $minCoveredMsi);

        $noProgress = (bool) $input->getOption(self::OPTION_NO_PROGRESS);
        $forceProgress = (bool) $input->getOption(self::OPTION_FORCE_PROGRESS);

        Assert::false(
            $noProgress && $forceProgress,
            sprintf(
                'Cannot pass both "%s" and "%s" option: use none or only one of them',
                self::OPTION_NO_PROGRESS,
                self::OPTION_FORCE_PROGRESS,
            ),
        );

        self::assertTestFrameworkOptionsAreNotBothProvided($io);

        return $this->getApplication()->getContainer()->withValues(
            logger: $logger,
            output: $io->getOutput(),
            configFile: $configFile,
            mutatorsInput: $commandHelper->getStringOption(self::OPTION_MUTATORS, Container::DEFAULT_MUTATORS_INPUT),
            numberOfShownMutations: $commandHelper->getNumberOfShownMutations(),
            logVerbosity: $commandHelper->getStringOption(self::OPTION_LOG_VERBOSITY, Container::DEFAULT_LOG_VERBOSITY),
            debug: DebugOption::get($io),
            // To keep in sync with Container::DEFAULT_WITH_UNCOVERED
            withUncovered: (bool) $input->getOption(self::OPTION_WITH_UNCOVERED),
            loggerName: self::getMutationAnalysisLoggerName(
                $commandHelper,
                (bool) $input->getOption(self::OPTION_TEAMCITY),
            ),
            // To keep in sync with Container::DEFAULT_NO_PROGRESS
            noProgress: $noProgress,
            forceProgress: $forceProgress,
            existingCoveragePath: $commandHelper->getStringOption(self::OPTION_COVERAGE, Container::DEFAULT_EXISTING_COVERAGE_PATH),
            initialTestsPhpOptions: InitialTestsPhpOptionsOption::get($io),
            // To keep in sync with Container::DEFAULT_SKIP_INITIAL_TESTS
            skipInitialTests: (bool) $input->getOption(self::OPTION_SKIP_INITIAL_TESTS),
            // To keep in sync with Container::DEFAULT_IGNORE_MSI_WITH_NO_MUTATIONS
            ignoreMsiWithNoMutations: $commandHelper->getIgnoreMsiWithNoMutations(),
            minMsi: MsiParser::parse($minMsi, $msiPrecision, self::OPTION_MIN_MSI),
            minCoveredMsi: MsiParser::parse($minCoveredMsi, $msiPrecision, self::OPTION_MIN_COVERED_MSI),
            timeoutsAsEscaped: $commandHelper->getTimeoutsAsEscaped(),
            maxTimeouts: $commandHelper->getMaxTimeouts(),
            maxEscapedMutants: $commandHelper->getMaxEscapedMutants(),
            msiPrecision: $msiPrecision,
            testFramework: TestFrameworkOption::get($io),
            testFrameworkExtraOptions: TestFrameworkOptionsOption::get($io),
            testFrameworkExtraArgs: TestFrameworkExtraArgsOption::get($io),
            staticAnalysisToolOptions: $commandHelper->getStringOption(self::OPTION_STATIC_ANALYSIS_TOOL_OPTIONS, Container::DEFAULT_STATIC_ANALYSIS_TOOL_OPTIONS),
            sourceFilter: SourceFilterOptions::get($io, PathsArgument::get($io)),
            threadCount: ThreadsOption::get($io),
            dotsPerRow: $commandHelper->getDotsPerRow(),
            // To keep in sync with Container::DEFAULT_DRY_RUN
            dryRun: (bool) $input->getOption(self::OPTION_DRY_RUN),
            useGitHubLogger: $commandHelper->getUseGitHubLogger(),
            gitlabLogFilePath: $commandHelper->getStringOption(self::OPTION_LOGGER_GITLAB, Container::DEFAULT_GITLAB_LOGGER_PATH),
            htmlLogFilePath: $commandHelper->getStringOption(self::OPTION_LOGGER_HTML, Container::DEFAULT_HTML_LOGGER_PATH),
            textLogFilePath: $commandHelper->getStringOption(self::OPTION_LOGGER_TEXT, Container::DEFAULT_TEXT_LOGGER_PATH),
            summaryJsonLogFilePath: $commandHelper->getStringOption(self::OPTION_LOGGER_SUMMARY_JSON, Container::DEFAULT_SUMMARY_JSON_LOGGER_PATH),
            jsonLogFilePath: $commandHelper->getStringOption(self::OPTION_LOGGER_JSON, Container::DEFAULT_JSON_LOGGER_PATH),
            useNoopMutators: (bool) $input->getOption(self::OPTION_USE_NOOP_MUTATORS),
            executeOnlyCoveringTestCases: (bool) $input->getOption(self::OPTION_EXECUTE_ONLY_COVERING_TEST_CASES),
            mapSourceClassToTestStrategy: MapSourceClassToTestOption::get($io),
            projectDirectory: $this->getProjectDirectory($io),
            staticAnalysisTool: $commandHelper->getStringOption(self::OPTION_STATIC_ANALYSIS_TOOL, Container::DEFAULT_STATIC_ANALYSIS_TOOL),
            mutantIds: $commandHelper->getStringListOption(self::OPTION_MUTANT_ID),
        );
    }

    private static function assertTestFrameworkOptionsAreNotBothProvided(IO $io): void
    {
        Assert::false(
            TestFrameworkOptionsOption::isProvided($io)
                && TestFrameworkExtraArgsOption::isProvided($io),
            sprintf(
                'Cannot pass both the legacy option "--%s" and "--%s".',
                TestFrameworkOptionsOption::NAME,
                TestFrameworkExtraArgsOption::NAME,
            ),
        );
    }

    /**
     * @throws ProcessTimedOutException
     * @throws ProcessException
     */
    private function installTestFrameworkIfNeeded(Container $container, IO $io): void
    {
        $installationDecider = $container->getAdapterInstallationDecider();

        $configuration = $container->getConfiguration();
        $configTestFramework = $configuration->testFramework;

        $adapterName = TestFrameworkOption::get($io) ?? $configTestFramework;

        if (!$installationDecider->shouldBeInstalled($adapterName, $io)) {
            return;
        }

        $io->newLine();
        $io->writeln(sprintf(
            'Installing <comment>%s</comment>...',
            AdapterInstaller::OFFICIAL_ADAPTERS_MAP[$adapterName],
        ));

        $container->getAdapterInstaller()->install($adapterName);
    }

    /**
     * @param non-empty-string|null $configFile
     *
     * @throws ProcessTimedOutException
     * @throws ProcessException
     */
    private function startUp(
        Container $container,
        ?string $configFile,
        ConsoleOutput $consoleOutput,
        LoggerInterface $logger,
        IO $io,
    ): void {
        $locator = $container->getRootsFileOrDirectoryLocator();

        if ($configFile !== null) {
            $locator->locate($configFile);
        } else {
            $this->runConfigurationCommand($locator, $io);
        }

        $this->installTestFrameworkIfNeeded($container, $io);

        // Check if the application needs a restart _after_ configuring the command or adding
        // a missing test framework
        XdebugHandler::check($logger);

        $application = $this->getApplication();

        $io->writeln($application->getHelp());
        $io->newLine();

        $this->logRunningWithDebugger($consoleOutput);

        if (!$application->isAutoExitEnabled()) {
            // When we're not in control of exit codes, that means it's the caller
            // responsibility to disable xdebug if it isn't needed. As of writing
            // that's only the case during E2E testing. Show a warning nevertheless.

            $consoleOutput->logNotInControlOfExitCodes();
        }

        $config = $container->getConfiguration();

        $consoleOutput->logRunningWithThreadCount($config->threadCount);

        $container->getFileSystem()->mkdir($config->tmpDir);

        LogVerbosity::convertVerbosityLevel($io->getInput(), $consoleOutput);

        $container->getSubscriberRegisterer()->registerSubscribers();

        $container->getEventDispatcher()->dispatch(new ApplicationExecutionWasStarted());
    }

    private function runConfigurationCommand(Locator $locator, IO $io): void
    {
        try {
            $locator->locateOneOf(SchemaConfigurationLoader::POSSIBLE_DEFAULT_CONFIG_FILE_NAMES);
        } catch (FileNotFound|FileOrDirectoryNotFound) {
            $configureCommand = $this->getApplication()->find('configure');

            $args = [
                sprintf('--%s', TestFrameworkOption::NAME) => $io->getInput()->getOption(TestFrameworkOption::NAME) ?: TestFrameworkTypes::PHPUNIT,
            ];

            $newInput = new ArrayInput($args);
            $newInput->setInteractive($io->isInteractive());
            $configureCommand->run($newInput, $io->getOutput());
        }
    }

    private function logRunningWithDebugger(ConsoleOutput $consoleOutput): void
    {
        if (PHP_SAPI === 'phpdbg') {
            $consoleOutput->logRunningWithDebugger(PHP_SAPI);
        } elseif (extension_loaded('xdebug')) {
            $consoleOutput->logRunningWithDebugger('Xdebug');
        } elseif (extension_loaded('pcov')) {
            $consoleOutput->logRunningWithDebugger('PCOV');
        } elseif (extension_loaded('turbocov')) {
            $consoleOutput->logRunningWithDebugger('turbocov');
        }
    }

    private static function getMutationAnalysisLoggerName(
        RunCommandHelper $commandHelper,
        bool $teamcity,
    ): MutationAnalysisLoggerName {
        $formatter = $teamcity
            ? MutationAnalysisLoggerName::TEAMCITY->value
            : $commandHelper->getStringOption(
                self::OPTION_FORMATTER,
                Container::DEFAULT_FORMATTER_NAME->value,
            );

        Assert::oneOf(
            $formatter,
            array_column(MutationAnalysisLoggerName::cases(), 'value'),
            sprintf(
                'The value of option `--formatter` must be one of %s. %%s provided.',
                MutationAnalysisLoggerName::quotedCommaSeparatedList(),
            ),
        );

        return MutationAnalysisLoggerName::from($formatter);
    }

    /**
     * @return non-empty-string|null Absolute path.
     */
    private function getProjectDirectory(IO $io): ?string
    {
        $directory = trim((string) $io->getInput()->getOption(self::OPTION_LOGGER_PROJECT_ROOT_DIRECTORY));

        if ($directory === '') {
            return null;
        }

        $fileSystem = $this->getApplication()->getContainer()->getFileSystem();
        $canonicalDirectory = Path::canonicalize($directory);

        Assert::true(
            $fileSystem->isAbsolutePath($canonicalDirectory),
            sprintf(
                'Expected the path "%s" to be an absolute path.',
                str_replace('%', '%%', $canonicalDirectory),
            ),
        );
        Assert::true(
            $fileSystem->isReadableDirectory($canonicalDirectory),
            sprintf(
                'Expected the path "%s" to point to a readable directory.',
                str_replace('%', '%%', $canonicalDirectory),
            ),
        );
        Assert::stringNotEmpty($canonicalDirectory);

        return $canonicalDirectory;
    }
}
