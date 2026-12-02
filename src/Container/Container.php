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

namespace Infection\Container;

use function array_filter;
use function array_keys;
use Closure;
use DIContainer\Container as DIContainer;
use function dirname;
use Infection\CI\MemoizedCiDetector;
use Infection\CI\NullCiDetector;
use Infection\Configuration\Configuration;
use Infection\Configuration\ConfigurationFactory;
use Infection\Configuration\ProjectDirectoryProvider\ChainProjectDirectoryProvider;
use Infection\Configuration\ProjectDirectoryProvider\CurrentWorkingDirectoryProvider;
use Infection\Configuration\ProjectDirectoryProvider\EnvironmentVariableBasedProjectDirectoryProvider;
use Infection\Configuration\ProjectDirectoryProvider\GitProjectDirectoryProvider;
use Infection\Configuration\ProjectDirectoryProvider\ProjectDirectoryProvider;
use Infection\Configuration\Schema\SchemaConfiguration;
use Infection\Configuration\Schema\SchemaConfigurationFileLoader;
use Infection\Configuration\Schema\SchemaConfigurationLoader;
use Infection\Configuration\SourceFilter\GitDiffFilter;
use Infection\Configuration\SourceFilter\IncompleteGitDiffFilter;
use Infection\Configuration\SourceFilter\PlainFilter;
use Infection\Configuration\SourceFilter\PositionalArgumentsFilter;
use Infection\Console\ConsoleOutput;
use Infection\Console\Input\MsiParser;
use Infection\Console\LogVerbosity;
use Infection\Container\Builder\AgentGuidanceReporterBuilder;
use Infection\Container\Builder\IndexXmlCoverageParserBuilder;
use Infection\Differ\DiffColorizer;
use Infection\Differ\Differ;
use Infection\Differ\DiffSourceCodeMatcher;
use Infection\Differ\UnifiedDiffOutputBuilder;
use Infection\Engine;
use Infection\Event\EventDispatcher\EventCollectingEventDispatcher;
use Infection\Event\EventDispatcher\EventDispatcher;
use Infection\Event\EventDispatcher\SyncEventDispatcher;
use Infection\Event\Subscriber\ChainSubscriberFactory;
use Infection\Event\Subscriber\CleanUpAfterMutationTestingFinishedSubscriberFactory;
use Infection\Event\Subscriber\DispatchPcntlSignalSubscriber;
use Infection\Event\Subscriber\InitialStaticAnalysisExecutionLoggerSubscriber;
use Infection\Event\Subscriber\InitialTestsExecutionLoggerSubscriber;
use Infection\Event\Subscriber\MutationAnalysisLoggerSubscriber;
use Infection\Event\Subscriber\MutationGenerationLoggerSubscriber;
use Infection\Event\Subscriber\MutationTestingResultsCollectorSubscriber;
use Infection\Event\Subscriber\ReportAfterMutationTestingFinishedSubscriber;
use Infection\Event\Subscriber\StopInfectionOnSigintSignalSubscriber;
use Infection\Event\Subscriber\SubscriberRegisterer;
use Infection\ExtensionInstaller\GeneratedExtensionsConfig;
use Infection\FileSystem\DummyFileSystem;
use Infection\FileSystem\FileStore;
use Infection\FileSystem\FileSystem;
use Infection\FileSystem\Finder\ComposerExecutableFinder;
use Infection\FileSystem\Finder\ConcreteComposerExecutableFinder;
use Infection\FileSystem\Finder\MemoizedComposerExecutableFinder;
use Infection\FileSystem\Finder\StaticAnalysisToolExecutableFinder;
use Infection\FileSystem\Finder\TestFrameworkFinder;
use Infection\FileSystem\Locator\FileOrDirectoryNotFound;
use Infection\FileSystem\Locator\RootsFileLocator;
use Infection\FileSystem\Locator\RootsFileOrDirectoryLocator;
use Infection\FileSystem\ProjectDirProvider;
use Infection\Git\CiAwareGit;
use Infection\Git\CommandLineGit;
use Infection\Git\Git;
use Infection\Logger\ArtefactCollection\InitialStaticAnalysisExecution\InitialStaticAnalysisExecutionLogger;
use Infection\Logger\ArtefactCollection\InitialStaticAnalysisExecution\InitialStaticAnalysisExecutionLoggerFactory;
use Infection\Logger\ArtefactCollection\InitialTestsExecution\InitialTestsExecutionLogger;
use Infection\Logger\ArtefactCollection\InitialTestsExecution\InitialTestsExecutionLoggerFactory;
use Infection\Logger\MutationAnalysis\MutationAnalysisLogger;
use Infection\Logger\MutationAnalysis\MutationAnalysisLoggerFactory;
use Infection\Logger\MutationAnalysis\MutationAnalysisLoggerName;
use Infection\Logger\MutationAnalysis\TeamCity\TeamCity;
use Infection\Logger\MutationGeneration\MutationGenerationDiagnosticLogger;
use Infection\Logger\MutationGeneration\MutationGenerationLogger;
use Infection\Logger\MutationGeneration\MutationGenerationLoggerFactory;
use Infection\Logger\MutationGeneration\PsrMutationGenerationDiagnosticLogger;
use Infection\Metrics\FilteringResultsCollectorFactory;
use Infection\Metrics\MaxTimeoutsChecker;
use Infection\Metrics\MetricsCalculator;
use Infection\Metrics\MinMsiChecker;
use Infection\Metrics\ResultsCollector;
use Infection\Metrics\TargetDetectionStatusesProvider;
use Infection\Mutant\MutantCodeFactory;
use Infection\Mutant\MutantFactory;
use Infection\Mutation\FileMutationGenerator;
use Infection\Mutation\MutationGenerator;
use Infection\Mutator\IgnoreUsage\IgnoreUsageTracker;
use Infection\Mutator\IgnoreUsage\UnmatchedIgnoresChecker;
use Infection\Mutator\MutatorFactory;
use Infection\Mutator\MutatorResolver;
use Infection\PhpParser\FileParser;
use Infection\PhpParser\InfectionPrettyPrinter;
use Infection\PhpParser\NodeDumper\NodeDumper;
use Infection\PhpParser\NodeTraverserFactory;
use Infection\Process\Factory\InitialTestsRunProcessFactory;
use Infection\Process\Factory\MutantProcessContainerFactory;
use Infection\Process\Factory\TestFrameworkMutantProcessFactory;
use Infection\Process\Runner\DryProcessRunner;
use Infection\Process\Runner\InitialTestsRunner;
use Infection\Process\Runner\MutationTestingRunner;
use Infection\Process\Runner\ParallelProcessRunner;
use Infection\Process\Runner\ProcessRunner;
use Infection\Process\SymfonyProcessShellCommandRunner;
use Infection\Report\ComposableReporter;
use Infection\Report\DebugEventsDataProducer;
use Infection\Report\Framework\Writer\FileWriter;
use Infection\Reporter\AdvisoryReporter;
use Infection\Reporter\FederatedReporter;
use Infection\Reporter\FileLocationReporter;
use Infection\Reporter\FileReporterFactory;
use Infection\Reporter\Html\StrykerHtmlReportBuilder;
use Infection\Reporter\Reporter;
use Infection\Reporter\ShowMetricsReporter;
use Infection\Reporter\ShowMutationsReporter;
use Infection\Reporter\StrykerReporterFactory;
use Infection\Resource\Listener\PerformanceLoggerSubscriber;
use Infection\Resource\Memory\MemoryFormatter;
use Infection\Resource\Time\Stopwatch;
use Infection\Resource\Time\TimeFormatter;
use Infection\Source\Collector\LazySourceCollector;
use Infection\Source\Collector\MemoizedSourceCollector;
use Infection\Source\Collector\SourceCollector;
use Infection\Source\Collector\SourceCollectorFactory;
use Infection\Source\Exception\NoSourceFound;
use Infection\Source\MatcherLine\GitDiffSourceLineMatcher;
use Infection\Source\MatcherLine\NullSourceLineMatcher;
use Infection\Source\MatcherLine\SourceLineMatcher;
use Infection\Source\PreloadedSourceChecker;
use Infection\StaticAnalysis\Config\StaticAnalysisConfigLocator;
use Infection\StaticAnalysis\StaticAnalysisToolFactory;
use Infection\TestFramework\AdapterInstallationDecider;
use Infection\TestFramework\AdapterInstaller;
use Infection\TestFramework\Config\TestFrameworkConfigLocator;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use Infection\TestFramework\Contracts\StaticAnalysisTestFramework;
use Infection\TestFramework\Contracts\TestFramework;
use Infection\TestFramework\Coverage\CoverageCheckerFactory;
use Infection\TestFramework\Coverage\CoveredTraceProvider;
use Infection\TestFramework\Coverage\JUnit\JUnitReportLocator;
use Infection\TestFramework\Coverage\JUnit\JUnitTestExecutionInfoAdder;
use Infection\TestFramework\Coverage\JUnit\JUnitTestFileDataProvider;
use Infection\TestFramework\Coverage\JUnit\MemoizedTestFileDataProvider;
use Infection\TestFramework\Coverage\JUnit\TestFileDataProvider;
use Infection\TestFramework\Coverage\XmlReport\IndexXmlCoverageLocator;
use Infection\TestFramework\Coverage\XmlReport\IndexXmlCoverageParser;
use Infection\TestFramework\Coverage\XmlReport\PhpUnitXmlCoverageTraceProvider;
use Infection\TestFramework\Coverage\XmlReport\XmlCoverageParser;
use Infection\TestFramework\Factory;
use Infection\TestFramework\TestFrameworkExtraOptionsFilter;
use Infection\TestFramework\Tracing\Trace\LineRangeCalculator;
use Infection\TestFramework\Tracing\TraceProvider;
use Infection\TestFramework\Tracing\TraceProviderAdapterTracer;
use Infection\TestFramework\Tracing\Tracer;
use OndraM\CiDetector\CiDetector;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinterAbstract;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SebastianBergmann\Diff\Differ as BaseDiffer;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Process\PhpExecutableFinder;
use Webmozart\Assert\Assert;

/**
 * @internal
 */
final class Container extends DIContainer
{
    public const null DEFAULT_CONFIG_FILE = null;

    public const string DEFAULT_MUTATORS_INPUT = '';

    public const int DEFAULT_SHOW_MUTATIONS = 20;

    public const string DEFAULT_LOG_VERBOSITY = LogVerbosity::NORMAL;

    public const bool DEFAULT_DEBUG = false;

    public const bool DEFAULT_WITH_UNCOVERED = false;

    public const DEFAULT_FORMATTER_NAME = MutationAnalysisLoggerName::DOT;

    public const array DEFAULT_MUTANT_IDS = [];

    public const null DEFAULT_GIT_DIFF_FILTER = null;

    public const null DEFAULT_GIT_DIFF_BASE = null;

    public const null DEFAULT_USE_GITHUB_LOGGER = null;

    public const null DEFAULT_GITLAB_LOGGER_PATH = null;

    public const null DEFAULT_LOGGER_PROJECT_ROOT_DIRECTORY = null;

    public const null DEFAULT_HTML_LOGGER_PATH = null;

    public const null DEFAULT_TEXT_LOGGER_PATH = null;

    public const null DEFAULT_SUMMARY_JSON_LOGGER_PATH = null;

    public const null DEFAULT_JSON_LOGGER_PATH = null;

    public const bool DEFAULT_USE_NOOP_MUTATORS = false;

    public const bool DEFAULT_EXECUTE_ONLY_COVERING_TEST_CASES = false;

    public const bool DEFAULT_NO_PROGRESS = false;

    public const bool DEFAULT_FORCE_PROGRESS = false;

    public const null DEFAULT_EXISTING_COVERAGE_PATH = null;

    public const null DEFAULT_INITIAL_TESTS_PHP_OPTIONS = null;

    public const bool DEFAULT_SKIP_INITIAL_TESTS = false;

    public const bool DEFAULT_IGNORE_MSI_WITH_NO_MUTATIONS = false;

    public const null DEFAULT_MIN_MSI = null;

    public const null DEFAULT_MIN_COVERED_MSI = null;

    public const bool DEFAULT_TIMEOUTS_AS_ESCAPED = false;

    public const null DEFAULT_MAX_TIMEOUTS = null;

    public const int DEFAULT_MSI_PRECISION = MsiParser::DEFAULT_PRECISION;

    public const null DEFAULT_TEST_FRAMEWORK = null;

    public const null DEFAULT_STATIC_ANALYSIS_TOOL = null;

    public const null DEFAULT_STATIC_ANALYSIS_TOOL_OPTIONS = null;

    public const null DEFAULT_FILTER = null;

    public const null DEFAULT_THREAD_COUNT = null;

    public const null DEFAULT_DOTS_PER_ROW = null;

    public const bool DEFAULT_DRY_RUN = false;

    public const null DEFAULT_MAP_SOURCE_CLASS_TO_TEST_STRATEGY = null;

    public static function create(): self
    {
        $container = new self([
            IndexXmlCoverageParser::class => IndexXmlCoverageParserBuilder::class,
            Tracer::class => static fn (self $container) => new TraceProviderAdapterTracer(
                $container->getTraceProvider(),
            ),
            TraceProvider::class => static fn (self $container): TraceProvider => new CoveredTraceProvider(
                $container->getPhpUnitXmlCoverageTraceProvider(),
                $container->getJUnitTestExecutionInfoAdder(),
            ),
            PhpUnitXmlCoverageTraceProvider::class => static fn (self $container): PhpUnitXmlCoverageTraceProvider => new PhpUnitXmlCoverageTraceProvider(
                $container->getIndexXmlCoverageLocator(),
                $container->getIndexXmlCoverageParser(),
                $container->getXmlCoverageParser(),
            ),
            IndexXmlCoverageLocator::class => static fn (self $container) => IndexXmlCoverageLocator::create(
                $container->getFileSystem(),
                $container->getConfiguration()->coveragePath,
            ),
            RootsFileOrDirectoryLocator::class => static fn (self $container): RootsFileOrDirectoryLocator => new RootsFileOrDirectoryLocator(
                [$container->getProjectDir()],
                $container->getFileSystem(),
            ),
            CoverageCheckerFactory::class => static fn (self $container): CoverageCheckerFactory => new CoverageCheckerFactory(
                $container->getConfiguration(),
                $container->getJUnitReportLocator(),
                $container->getIndexXmlCoverageLocator(),
            ),
            Factory::class => static function (self $container): Factory {
                $config = $container->getConfiguration();

                return new Factory(
                    $config->tmpDir,
                    $container->getProjectDir(),
                    $container->getTestFrameworkConfigLocator(),
                    $container->getTestFrameworkFinder(),
                    $container->getJUnitReportLocator()->getDefaultLocation(),
                    $config,
                    $container->getSourceCollector(),
                    GeneratedExtensionsConfig::EXTENSIONS,
                    $container->getShellCommandRunner(),
                    $container->getFileSystem(),
                    $container->getConsoleOutput(),
                    $container->getLogger(),
                    $container->getCoverageCheckerFactory(),
                    $container->getInitialTestsRunner(),
                    $container->getMutantProcessContainerFactory(),
                    $container->getTestFrameworkExtraOptionsFilter(),
                );
            },
            StaticAnalysisToolFactory::class => static function (self $container): StaticAnalysisToolFactory {
                $config = $container->getConfiguration();

                return new StaticAnalysisToolFactory(
                    $config,
                    $container->getStaticAnalysisToolExecutableFinder(),
                    $container->getStaticAnalysisConfigLocator(),
                    $container->getShellCommandRunner(),
                    new PhpExecutableFinder(),
                    $container->getFileSystem(),
                    $container->getEventDispatcher(),
                );
            },
            MutantFactory::class => static fn (self $container): MutantFactory => new MutantFactory(
                $container->getConfiguration()->tmpDir,
                $container->getDiffer(),
                $container->getMutantCodeFactory(),
            ),
            Differ::class => static fn (): Differ => new Differ(new BaseDiffer(new UnifiedDiffOutputBuilder())),
            EventDispatcher::class => static fn (self $container): EventDispatcher => $container->getConfiguration()->logs->debugEventsLogFilePath === null
                ? new SyncEventDispatcher()
                : new EventCollectingEventDispatcher(
                    new SyncEventDispatcher(),
                ),
            ParallelProcessRunner::class => static fn (self $container): ParallelProcessRunner => new ParallelProcessRunner(
                $container->getConfiguration()->threadCount,
            ),
            TestFrameworkConfigLocator::class => static fn (self $container): TestFrameworkConfigLocator => new TestFrameworkConfigLocator(
                (string) $container->getConfiguration()->phpUnit->configDir,
                $container->getFileSystem(),
            ),
            StaticAnalysisConfigLocator::class => static fn (self $container): StaticAnalysisConfigLocator => new StaticAnalysisConfigLocator(
                (string) $container->getConfiguration()->phpStan->configDir,
                $container->getFileSystem(),
            ),
            MemoizedTestFileDataProvider::class => static fn (self $container): TestFileDataProvider => new MemoizedTestFileDataProvider(
                new JUnitTestFileDataProvider($container->getJUnitReportLocator()),
            ),
            Parser::class => static fn (): Parser => (new ParserFactory())->createForHostVersion(),
            PrettyPrinterAbstract::class => InfectionPrettyPrinter::class,
            MetricsCalculator::class => static fn (self $container): MetricsCalculator => new MetricsCalculator(
                $container->getConfiguration()->msiPrecision,
                $container->getConfiguration()->timeoutsAsEscaped,
            ),
            SchemaConfigurationLoader::class => static fn (self $container): SchemaConfigurationLoader => new SchemaConfigurationLoader(
                $container->getRootsFileLocator(),
                $container->getSchemaConfigurationFileLoader(),
            ),
            RootsFileLocator::class => static fn (self $container): RootsFileLocator => new RootsFileLocator(
                [$container->getProjectDir()],
                $container->getFileSystem(),
            ),
            JUnitReportLocator::class => static fn (self $container) => JUnitReportLocator::create(
                $container->getFileSystem(),
                $container->getConfiguration()->coveragePath,
            ),
            MinMsiChecker::class => static function (self $container): MinMsiChecker {
                $config = $container->getConfiguration();

                return new MinMsiChecker(
                    $container->getConsoleOutput(),
                    $config->ignoreMsiWithNoMutations,
                    (float) $config->minMsi,
                    (float) $config->minCoveredMsi,
                );
            },
            IgnoreUsageTracker::class => static fn (): IgnoreUsageTracker => new IgnoreUsageTracker(enabled: false),
            UnmatchedIgnoresChecker::class => static function (self $container): UnmatchedIgnoresChecker {
                $config = $container->getConfiguration();

                return new UnmatchedIgnoresChecker(
                    $container->getIgnoreUsageTracker(),
                    $container->getConsoleOutput(),
                    $container->getMutatorResolver(),
                    $container->getSchemaConfiguration()->mutators,
                    array_keys($config->mutators),
                    $config->configurationPathname,
                    Path::getDirectory($config->configurationPathname),
                    $container->getSchemaConfiguration()->unmatchedIgnores ?? UnmatchedIgnoresChecker::MODE_WARN,
                );
            },
            MaxTimeoutsChecker::class => static fn (self $container): MaxTimeoutsChecker => new MaxTimeoutsChecker(
                $container->getConfiguration()->maxTimeouts,
            ),
            ChainSubscriberFactory::class => static function (self $container): ChainSubscriberFactory {
                $subscriberFactories = [
                    $container->get(InitialTestsExecutionLoggerSubscriber::class),
                    $container->get(MutationGenerationLoggerSubscriber::class),
                    $container->get(MutationTestingResultsCollectorSubscriber::class),
                    $container->get(MutationAnalysisLoggerSubscriber::class),
                    $container->get(ReportAfterMutationTestingFinishedSubscriber::class),
                    $container->get(PerformanceLoggerSubscriber::class),
                    $container->getCleanUpAfterMutationTestingFinishedSubscriberFactory(),
                    $container->get(StopInfectionOnSigintSignalSubscriber::class),
                    $container->get(DispatchPcntlSignalSubscriber::class),
                ];

                if ($container->getConfiguration()->isStaticAnalysisEnabled()) {
                    $subscriberFactories[] = $container->get(InitialStaticAnalysisExecutionLoggerSubscriber::class);
                }

                return new ChainSubscriberFactory(...$subscriberFactories);
            },
            CleanUpAfterMutationTestingFinishedSubscriberFactory::class => static function (self $container): CleanUpAfterMutationTestingFinishedSubscriberFactory {
                $config = $container->getConfiguration();

                return new CleanUpAfterMutationTestingFinishedSubscriberFactory(
                    $config->isDebugEnabled,
                    $container->getFileSystem(),
                    $config->tmpDir,
                );
            },
            InitialTestsExecutionLoggerFactory::class => static function (self $container): InitialTestsExecutionLoggerFactory {
                $config = $container->getConfiguration();

                return new InitialTestsExecutionLoggerFactory(
                    $config->noProgress,
                    $container->getTestFramework(),
                    $config->isDebugEnabled,
                    $container->getOutput(),
                );
            },
            InitialTestsExecutionLogger::class => static fn (self $container): InitialTestsExecutionLogger => $container->get(InitialTestsExecutionLoggerFactory::class)->create(),
            InitialStaticAnalysisExecutionLoggerFactory::class => static function (self $container): InitialStaticAnalysisExecutionLoggerFactory {
                $config = $container->getConfiguration();

                return new InitialStaticAnalysisExecutionLoggerFactory(
                    $config->noProgress,
                    $config->isDebugEnabled,
                    $container->getStaticAnalysisTestFramework(),
                    $container->getOutput(),
                );
            },
            InitialStaticAnalysisExecutionLogger::class => static fn (self $container): InitialStaticAnalysisExecutionLogger => $container->get(InitialStaticAnalysisExecutionLoggerFactory::class)->create(),
            MutationGenerationLogger::class => static fn (self $container): MutationGenerationLogger => $container->get(MutationGenerationLoggerFactory::class)->create(),
            MutationGenerationDiagnosticLogger::class => static fn (self $container): MutationGenerationDiagnosticLogger => new PsrMutationGenerationDiagnosticLogger(
                $container->getLogger(),
                !$container->getConfiguration()->noProgress,
            ),
            MutationGenerationLoggerFactory::class => static fn (self $container): MutationGenerationLoggerFactory => new MutationGenerationLoggerFactory(
                $container->getConfiguration()->noProgress,
                $container->getOutput(),
                $container->getMutationGenerationDiagnosticLogger(),
            ),
            MutationTestingResultsCollectorSubscriber::class => static fn (self $container): MutationTestingResultsCollectorSubscriber => new MutationTestingResultsCollectorSubscriber(
                ...array_filter([
                    $container->getMetricsCalculator(),
                    $container->getFilteringResultsCollectorFactory()->create(
                        $container->getResultsCollector(),
                    ),
                ]),
            ),
            PerformanceLoggerSubscriber::class => static fn (self $container): PerformanceLoggerSubscriber => new PerformanceLoggerSubscriber(
                $container->getStopwatch(),
                $container->getTimeFormatter(),
                $container->getMemoryFormatter(),
                $container->getConfiguration()->threadCount,
                $container->getOutput(),
            ),
            NodeTraverserFactory::class => static fn (self $container) => new NodeTraverserFactory(
                $container->getSourceLineMatcher(),
                $container->getLineRangeCalculator(),
                $container->getConfiguration()->mutateOnlyCoveredCode(),
                $container->getMutationGenerationDiagnosticLogger(),
                array_keys($container->getConfiguration()->mutators),
                $container->getConfiguration()->sourceFilter->symbolSelectors,
            ),
            FileReporterFactory::class => static function (self $container): FileReporterFactory {
                $config = $container->getConfiguration();

                return new FileReporterFactory(
                    $container->getMetricsCalculator(),
                    $container->getResultsCollector(),
                    $container->getFileSystem(),
                    $config->logVerbosity,
                    $config->isDebugEnabled,
                    $config->mutateOnlyCoveredCode(),
                    $container->getLogger(),
                    $container->getStrykerHtmlReportBuilder(),
                    $config->projectDirectory,
                    $config->processTimeout,
                );
            },
            Reporter::class => static function (self $container): Reporter {
                $output = $container->getOutput();
                $config = $container->getConfiguration();
                $debugEventsFilePath = $config->logs->debugEventsLogFilePath;

                $reporter = new FederatedReporter(
                    ...array_filter([
                        new ShowMutationsReporter(
                            $output,
                            $container->getResultsCollector(),
                            $container->getDiffColorizer(),
                            $config->numberOfShownMutations,
                            !$config->mutateOnlyCoveredCode(),
                            $config->timeoutsAsEscaped,
                        ),
                        new ShowMetricsReporter(
                            $output,
                            $container->getMetricsCalculator(),
                            !$config->mutateOnlyCoveredCode(),
                            $config->mutantIds,
                            $config->ignoreMsiWithNoMutations,
                            $config->minMsi,
                            $config->minCoveredMsi,
                        ),
                        new AdvisoryReporter($output),
                        $container->get(AgentGuidanceReporterBuilder::class)->build(),
                        $container->getFileReporterFactory()->createFromConfiguration(
                            $container->getConfiguration()->logs,
                        ),
                        $container->getStrykerLoggerFactory()->createFromLogEntries(
                            $container->getConfiguration()->logs,
                        ),
                        $debugEventsFilePath === null
                            ? null
                            : new ComposableReporter(
                                new DebugEventsDataProducer(
                                    $container->getEventCollectingEventDispatcher(),
                                ),
                                new FileWriter(
                                    $container->getFileSystem(),
                                    $debugEventsFilePath,
                                ),
                            ),
                    ]),
                );

                return new FileLocationReporter(
                    $reporter,
                    $output,
                    $config->numberOfShownMutations,
                );
            },
            TargetDetectionStatusesProvider::class => static function (self $container): TargetDetectionStatusesProvider {
                $config = $container->getConfiguration();

                return new TargetDetectionStatusesProvider(
                    $config->logs,
                    $config->logVerbosity,
                    $config->mutateOnlyCoveredCode(),
                    $config->numberOfShownMutations,
                    $config->timeoutsAsEscaped,
                );
            },
            // Autowiring also matches StaticAnalysisTestFramework when resolving TestFramework.
            Engine::class => static fn (self $container): Engine => new Engine(
                $container->getConfiguration(),
                $container->getTestFramework(),
                $container->getEventDispatcher(),
                $container->getMutationGenerator(),
                $container->getMutationTestingRunner(),
                $container->getMinMsiChecker(),
                $container->getMaxTimeoutsChecker(),
                $container->getMetricsCalculator(),
                $container->getPreloadedSourceChecker(),
                $container->getStaticAnalysisTestFramework(),
                $container->getUnmatchedIgnoresChecker(),
            ),
            JUnitTestExecutionInfoAdder::class => static fn (self $container): JUnitTestExecutionInfoAdder => new JUnitTestExecutionInfoAdder(
                $container->getTestFramework(),
                $container->get(MemoizedTestFileDataProvider::class),
            ),
            StaticAnalysisTestFramework::class => static fn (self $container) => $container->getStaticAnalysisToolFactory()->create(
                $container->getConfiguration()->staticAnalysisTool,
                $container->getConfiguration()->processTimeout,
            ),
            MutantProcessContainerFactory::class => static function (self $container): MutantProcessContainerFactory {
                $config = $container->getConfiguration();

                $mutantProcessKillerFactories = [];

                if ($config->isStaticAnalysisEnabled()) {
                    $mutantProcessKillerFactories[] = new TestFrameworkMutantProcessFactory($container->getStaticAnalysisTestFramework());
                }

                $configuration = $container->getConfiguration();

                return new MutantProcessContainerFactory(
                    $configuration->processTimeout,
                    $mutantProcessKillerFactories,
                    $container->getConfiguration(),
                );
            },
            MutationGenerator::class => static function (self $container): MutationGenerator {
                $config = $container->getConfiguration();

                return new MutationGenerator(
                    $container->getSourceCollector(),
                    $config->mutators,
                    $container->getEventDispatcher(),
                    $container->getFileMutationGenerator(),
                );
            },
            MutationTestingRunner::class => static function (self $container): MutationTestingRunner {
                $configuration = $container->getConfiguration();

                return new MutationTestingRunner(
                    $container->getTestFramework(),
                    $container->getMutantFactory(),
                    $container->getProcessRunner(),
                    $container->getEventDispatcher(),
                    $configuration->isDryRun
                        ? new DummyFileSystem()
                        : $container->getFileSystem(),
                    $container->getDiffSourceCodeMatcher(),
                    $configuration->noProgress,
                    $configuration->processTimeout,
                    $container->getIgnoreUsageTracker(),
                    $configuration->ignoreSourceCodeMutatorsMap,
                    $configuration->mutantIds,
                );
            },
            MemoizedComposerExecutableFinder::class => static fn (): ComposerExecutableFinder => new MemoizedComposerExecutableFinder(new ConcreteComposerExecutableFinder()),
            ShellCommandRunner::class => SymfonyProcessShellCommandRunner::class,
            Git::class => static fn (self $container): Git => new CiAwareGit(
                new CommandLineGit(
                    $container->getShellCommandRunner(),
                    $container->getLogger(),
                ),
                $container->getFileSystem(),
                $container->getLogger(),
            ),
            SourceLineMatcher::class => static function (self $container): SourceLineMatcher {
                $configuration = $container->getConfiguration();
                $sourceFilter = $configuration->sourceFilter->fileFilter;

                return $sourceFilter instanceof GitDiffFilter
                    ? new GitDiffSourceLineMatcher(
                        $container->getGit(),
                        $sourceFilter->base,
                        $sourceFilter->value,
                        $configuration->source->directories,
                        dirname($configuration->configurationPathname),
                    )
                    : new NullSourceLineMatcher();
            },
            SourceCollector::class => static fn (self $container): SourceCollector => new LazySourceCollector(
                static function () use ($container): SourceCollector {
                    $configuration = $container->getConfiguration();

                    return new MemoizedSourceCollector(
                        $container->get(SourceCollectorFactory::class)->create(
                            $configuration->source,
                            $configuration->sourceFilter->fileFilter,
                        ),
                    );
                },
            ),
            PreloadedSourceChecker::class => PreloadedSourceChecker::create(...),
            TeamCity::class => static fn (self $container): TeamCity => new TeamCity(
                $container->getConfiguration()->timeoutsAsEscaped,
                $container->getDiffer(),
            ),
            MutationAnalysisLoggerFactory::class => static fn (self $container): MutationAnalysisLoggerFactory => new MutationAnalysisLoggerFactory(
                $container->getOutput(),
                $container->get(TeamCity::class),
                $container->getConfiguration()->configurationPathname,
            ),
            ProjectDirectoryProvider::class => static fn (self $container): ProjectDirectoryProvider => new ChainProjectDirectoryProvider(
                new EnvironmentVariableBasedProjectDirectoryProvider(
                    $container->getFileSystem(),
                    // See https://docs.github.com/en/actions/reference/workflows-and-actions/variables
                    'GITHUB_WORKSPACE',
                ),
                new EnvironmentVariableBasedProjectDirectoryProvider(
                    $container->getFileSystem(),
                    // See https://docs.gitlab.com/ci/variables/predefined_variables/#predefined-variables
                    'CI_PROJECT_DIR',
                ),
                new GitProjectDirectoryProvider(
                    $container->getGit(),
                    $container->getLogger(),
                ),
                new CurrentWorkingDirectoryProvider(),
            ),
            TestFramework::class => static function (self $container): TestFramework {
                $config = $container->getConfiguration();

                return $container->getFactory()->create(
                    $config->testFramework,
                    $config->skipCoverage,
                );
            },
        ]);

        return $container->withValues(
            new NullLogger(),
            new NullOutput(),
        );
    }

    /**
     * @param non-empty-string|null $configFile
     * @param non-empty-string|null $projectDirectory Absolute path.
     * @param positive-int|'auto'|'max'|null $threadCount
     * @param positive-int|'max'|null $dotsPerRow
     * @param list<non-empty-string> $mutantIds
     */
    public function withValues(
        LoggerInterface $logger,
        OutputInterface $output,
        ?string $configFile = self::DEFAULT_CONFIG_FILE,
        string $mutatorsInput = self::DEFAULT_MUTATORS_INPUT,
        ?int $numberOfShownMutations = self::DEFAULT_SHOW_MUTATIONS,
        string $logVerbosity = self::DEFAULT_LOG_VERBOSITY,
        bool $debug = self::DEFAULT_DEBUG,
        bool $withUncovered = self::DEFAULT_WITH_UNCOVERED,
        MutationAnalysisLoggerName $loggerName = self::DEFAULT_FORMATTER_NAME,
        bool $noProgress = self::DEFAULT_NO_PROGRESS,
        bool $forceProgress = self::DEFAULT_FORCE_PROGRESS,
        ?string $existingCoveragePath = self::DEFAULT_EXISTING_COVERAGE_PATH,
        ?string $initialTestsPhpOptions = self::DEFAULT_INITIAL_TESTS_PHP_OPTIONS,
        bool $skipInitialTests = self::DEFAULT_SKIP_INITIAL_TESTS,
        ?bool $ignoreMsiWithNoMutations = self::DEFAULT_IGNORE_MSI_WITH_NO_MUTATIONS,
        ?float $minMsi = self::DEFAULT_MIN_MSI,
        ?float $minCoveredMsi = self::DEFAULT_MIN_COVERED_MSI,
        bool $timeoutsAsEscaped = self::DEFAULT_TIMEOUTS_AS_ESCAPED,
        ?int $maxTimeouts = self::DEFAULT_MAX_TIMEOUTS,
        int $msiPrecision = self::DEFAULT_MSI_PRECISION,
        ?string $testFramework = self::DEFAULT_TEST_FRAMEWORK,
        ?string $testFrameworkExtraOptions = null,
        ?string $testFrameworkExtraArgs = null,
        ?string $staticAnalysisToolOptions = self::DEFAULT_STATIC_ANALYSIS_TOOL_OPTIONS,
        PlainFilter|IncompleteGitDiffFilter|PositionalArgumentsFilter|null $sourceFilter = null,
        int|string|null $threadCount = self::DEFAULT_THREAD_COUNT,
        string|int|null $dotsPerRow = self::DEFAULT_DOTS_PER_ROW,
        bool $dryRun = self::DEFAULT_DRY_RUN,
        ?bool $useGitHubLogger = self::DEFAULT_USE_GITHUB_LOGGER,
        ?string $gitlabLogFilePath = self::DEFAULT_GITLAB_LOGGER_PATH,
        ?string $htmlLogFilePath = self::DEFAULT_HTML_LOGGER_PATH,
        ?string $textLogFilePath = self::DEFAULT_TEXT_LOGGER_PATH,
        ?string $summaryJsonLogFilePath = self::DEFAULT_SUMMARY_JSON_LOGGER_PATH,
        ?string $jsonLogFilePath = self::DEFAULT_JSON_LOGGER_PATH,
        bool $useNoopMutators = self::DEFAULT_USE_NOOP_MUTATORS,
        bool $executeOnlyCoveringTestCases = self::DEFAULT_EXECUTE_ONLY_COVERING_TEST_CASES,
        ?string $mapSourceClassToTestStrategy = self::DEFAULT_MAP_SOURCE_CLASS_TO_TEST_STRATEGY,
        ?string $projectDirectory = self::DEFAULT_LOGGER_PROJECT_ROOT_DIRECTORY,
        ?string $staticAnalysisTool = self::DEFAULT_STATIC_ANALYSIS_TOOL,
        array $mutantIds = self::DEFAULT_MUTANT_IDS,
    ): self {
        $clone = clone $this;

        if ($forceProgress) {
            Assert::false($noProgress, 'Cannot force progress and set no progress at the same time');
        }

        $clone->offsetSet(
            CiDetector::class,
            static fn (): CiDetector => $forceProgress ? new NullCiDetector() : new MemoizedCiDetector(),
        );

        $clone->offsetSet(
            LoggerInterface::class,
            static fn (): LoggerInterface => $logger,
        );

        $clone->offsetSet(
            SchemaConfiguration::class,
            static fn (self $container): SchemaConfiguration => $container->getSchemaConfigurationLoader()->loadConfiguration(
                array_filter(
                    [
                        $configFile,
                        ...SchemaConfigurationLoader::POSSIBLE_DEFAULT_CONFIG_FILE_NAMES,
                    ],
                ),
            ),
        );

        $clone->offsetSet(
            OutputInterface::class,
            static fn (): OutputInterface => $output,
        );

        // Ignores are only tracked in a complete run: when the run is narrowed to some files,
        // lines, mutators or mutants, an ignore can match nothing without being stale.
        $clone->offsetSet(
            IgnoreUsageTracker::class,
            static function (self $container) use ($mutatorsInput, $useNoopMutators): IgnoreUsageTracker {
                $config = $container->getConfiguration();
                $mode = $container->getSchemaConfiguration()->unmatchedIgnores ?? UnmatchedIgnoresChecker::MODE_WARN;

                return new IgnoreUsageTracker(
                    enabled: $mode !== UnmatchedIgnoresChecker::MODE_OFF
                        && $mutatorsInput === self::DEFAULT_MUTATORS_INPUT
                        && !$useNoopMutators
                        && $config->mutantIds === []
                        && !$config->sourceFilter->filtersFiles()
                        && $config->sourceFilter->symbolSelectors === [],
                );
            },
        );

        $clone->offsetSet(
            MutationAnalysisLogger::class,
            static fn (self $container): MutationAnalysisLogger => $container->getMutationAnalysisLoggerFactory()->create(
                $loggerName,
                $container->getConfiguration()->dotsPerRow,
            ),
        );

        $clone->offsetSet(
            Configuration::class,
            /**
             * @throws FileOrDirectoryNotFound
             * @throws NoSourceFound
             */
            static fn (self $container): Configuration => $container->getConfigurationFactory()->create(
                schema: $container->getSchemaConfiguration(),
                existingCoveragePath: $existingCoveragePath,
                initialTestsPhpOptions: $initialTestsPhpOptions,
                skipInitialTests: $skipInitialTests,
                logVerbosity: $logVerbosity,
                debug: $debug,
                withUncovered: $withUncovered,
                noProgress: $noProgress,
                ignoreMsiWithNoMutations: $ignoreMsiWithNoMutations,
                minMsi: $minMsi,
                numberOfShownMutations: $numberOfShownMutations,
                minCoveredMsi: $minCoveredMsi,
                timeoutsAsEscaped: $timeoutsAsEscaped,
                maxTimeouts: $maxTimeouts,
                msiPrecision: $msiPrecision,
                mutatorsInput: $mutatorsInput,
                testFramework: $testFramework,
                testFrameworkExtraOptions: $testFrameworkExtraOptions,
                testFrameworkExtraArgs: $testFrameworkExtraArgs,
                staticAnalysisToolOptions: $staticAnalysisToolOptions,
                sourceFilter: $sourceFilter,
                threadCount: $threadCount,
                dotsPerRow: $dotsPerRow,
                dryRun: $dryRun,
                useGitHubLogger: $useGitHubLogger,
                gitlabLogFilePath: $gitlabLogFilePath,
                htmlLogFilePath: $htmlLogFilePath,
                textLogFilePath: $textLogFilePath,
                summaryJsonLogFilePath: $summaryJsonLogFilePath,
                jsonLogFilePath: $jsonLogFilePath,
                useNoopMutators: $useNoopMutators,
                executeOnlyCoveringTestCases: $executeOnlyCoveringTestCases,
                mapSourceClassToTestStrategy: $mapSourceClassToTestStrategy,
                projectDirectory: $projectDirectory,
                staticAnalysisTool: $staticAnalysisTool,
                mutantIds: $mutantIds,
            ),
        );

        return $clone;
    }

    public function getFileSystem(): FileSystem
    {
        return $this->get(FileSystem::class);
    }

    public function getTracer(): Tracer
    {
        return $this->get(Tracer::class);
    }

    public function getTraceProvider(): TraceProvider
    {
        return $this->get(TraceProvider::class);
    }

    public function getDiffColorizer(): DiffColorizer
    {
        return $this->get(DiffColorizer::class);
    }

    public function getParser(): Parser
    {
        return $this->get(Parser::class);
    }

    public function getFileParser(): FileParser
    {
        return $this->get(FileParser::class);
    }

    public function getMetricsCalculator(): MetricsCalculator
    {
        return $this->get(MetricsCalculator::class);
    }

    public function getResultsCollector(): ResultsCollector
    {
        return $this->get(ResultsCollector::class);
    }

    public function getMutatorResolver(): MutatorResolver
    {
        return $this->get(MutatorResolver::class);
    }

    public function getMutatorFactory(): MutatorFactory
    {
        return $this->get(MutatorFactory::class);
    }

    public function getSubscriberRegisterer(): SubscriberRegisterer
    {
        return $this->get(SubscriberRegisterer::class);
    }

    public function getCleanUpAfterMutationTestingFinishedSubscriberFactory(): CleanUpAfterMutationTestingFinishedSubscriberFactory
    {
        return $this->get(CleanUpAfterMutationTestingFinishedSubscriberFactory::class);
    }

    public function getSourceCollector(): SourceCollector
    {
        return $this->get(SourceCollector::class);
    }

    public function getPreloadedSourceChecker(): PreloadedSourceChecker
    {
        return $this->get(PreloadedSourceChecker::class);
    }

    public function getNodeTraverserFactory(): NodeTraverserFactory
    {
        return $this->get(NodeTraverserFactory::class);
    }

    public function getFileMutationGenerator(): FileMutationGenerator
    {
        return $this->get(FileMutationGenerator::class);
    }

    public function getFileReporterFactory(): FileReporterFactory
    {
        return $this->get(FileReporterFactory::class);
    }

    public function getStrykerLoggerFactory(): StrykerReporterFactory
    {
        return $this->get(StrykerReporterFactory::class);
    }

    public function getReporter(): Reporter
    {
        return $this->get(Reporter::class);
    }

    public function getTargetDetectionStatusesProvider(): TargetDetectionStatusesProvider
    {
        return $this->get(TargetDetectionStatusesProvider::class);
    }

    public function getFilteringResultsCollectorFactory(): FilteringResultsCollectorFactory
    {
        return $this->get(FilteringResultsCollectorFactory::class);
    }

    public function getTestFramework(): TestFramework
    {
        return $this->get(TestFramework::class);
    }

    public function getInitialTestRunProcessFactory(): InitialTestsRunProcessFactory
    {
        return $this->get(InitialTestsRunProcessFactory::class);
    }

    public function getInitialTestsRunProcessFactory(): InitialTestsRunProcessFactory
    {
        return $this->get(InitialTestsRunProcessFactory::class);
    }

    public function getInitialTestsRunner(): InitialTestsRunner
    {
        return $this->get(InitialTestsRunner::class);
    }

    public function getStaticAnalysisTestFramework(): StaticAnalysisTestFramework
    {
        return $this->get(StaticAnalysisTestFramework::class);
    }

    public function getMutantProcessContainerFactory(): MutantProcessContainerFactory
    {
        return $this->get(MutantProcessContainerFactory::class);
    }

    public function getMutationGenerator(): MutationGenerator
    {
        return $this->get(MutationGenerator::class);
    }

    public function getMutationTestingRunner(): MutationTestingRunner
    {
        return $this->get(MutationTestingRunner::class);
    }

    public function getSchemaConfiguration(): SchemaConfiguration
    {
        return $this->get(SchemaConfiguration::class);
    }

    // Should throw all the exceptions ConfigurationFactory::create() can throw.
    /**
     * @throws FileOrDirectoryNotFound
     * @throws NoSourceFound
     */
    public function getConfiguration(): Configuration
    {
        return $this->get(Configuration::class);
    }

    public function getConsoleOutput(): ConsoleOutput
    {
        return $this->get(ConsoleOutput::class);
    }

    public function getEngine(): Engine
    {
        return $this->get(Engine::class);
    }

    public function getLineRangeCalculator(): LineRangeCalculator
    {
        return $this->get(LineRangeCalculator::class);
    }

    public function getSourceLineMatcher(): SourceLineMatcher
    {
        return $this->get(SourceLineMatcher::class);
    }

    public function getTestFrameworkFinder(): TestFrameworkFinder
    {
        return $this->get(TestFrameworkFinder::class);
    }

    public function getStaticAnalysisToolExecutableFinder(): StaticAnalysisToolExecutableFinder
    {
        return $this->get(StaticAnalysisToolExecutableFinder::class);
    }

    public function getTestFrameworkExtraOptionsFilter(): TestFrameworkExtraOptionsFilter
    {
        return $this->get(TestFrameworkExtraOptionsFilter::class);
    }

    public function getAdapterInstallationDecider(): AdapterInstallationDecider
    {
        return $this->get(AdapterInstallationDecider::class);
    }

    public function getAdapterInstaller(): AdapterInstaller
    {
        return $this->get(AdapterInstaller::class);
    }

    public function getCiDetector(): CiDetector
    {
        return $this->get(CiDetector::class);
    }

    public function getLogger(): LoggerInterface
    {
        return $this->get(LoggerInterface::class);
    }

    public function getMutationGenerationDiagnosticLogger(): MutationGenerationDiagnosticLogger
    {
        return $this->get(MutationGenerationDiagnosticLogger::class);
    }

    public function getOutput(): OutputInterface
    {
        return $this->get(OutputInterface::class);
    }

    public function getMutationAnalysisLoggerFactory(): MutationAnalysisLoggerFactory
    {
        return $this->get(MutationAnalysisLoggerFactory::class);
    }

    public function getMutationAnalysisLogger(): MutationAnalysisLogger
    {
        return $this->get(MutationAnalysisLogger::class);
    }

    public function getDiffSourceCodeMatcher(): DiffSourceCodeMatcher
    {
        return $this->get(DiffSourceCodeMatcher::class);
    }

    public function getShellCommandRunner(): ShellCommandRunner
    {
        return $this->get(ShellCommandRunner::class);
    }

    public function getGit(): Git
    {
        return $this->get(Git::class);
    }

    public function getStrykerHtmlReportBuilder(): StrykerHtmlReportBuilder
    {
        return $this->get(StrykerHtmlReportBuilder::class);
    }

    public function getComposerExecutableFinder(): ComposerExecutableFinder
    {
        return $this->get(MemoizedComposerExecutableFinder::class);
    }

    public function getMutantCodeFactory(): MutantCodeFactory
    {
        return $this->get(MutantCodeFactory::class);
    }

    public function getRootsFileOrDirectoryLocator(): RootsFileOrDirectoryLocator
    {
        return $this->get(RootsFileOrDirectoryLocator::class);
    }

    public function getCoverageCheckerFactory(): CoverageCheckerFactory
    {
        return $this->get(CoverageCheckerFactory::class);
    }

    public function getEventCollectingEventDispatcher(): EventCollectingEventDispatcher
    {
        $dispatcher = $this->getEventDispatcher();

        Assert::isInstanceOf(
            $dispatcher,
            EventCollectingEventDispatcher::class,
            'Event collection must be enabled to retrieve the collecting event dispatcher.',
        );

        return $dispatcher;
    }

    public function getEventDispatcher(): EventDispatcher
    {
        return $this->get(EventDispatcher::class);
    }

    public function getMinMsiChecker(): MinMsiChecker
    {
        return $this->get(MinMsiChecker::class);
    }

    public function getIgnoreUsageTracker(): IgnoreUsageTracker
    {
        return $this->get(IgnoreUsageTracker::class);
    }

    public function getUnmatchedIgnoresChecker(): UnmatchedIgnoresChecker
    {
        return $this->get(UnmatchedIgnoresChecker::class);
    }

    public function getMaxTimeoutsChecker(): MaxTimeoutsChecker
    {
        return $this->get(MaxTimeoutsChecker::class);
    }

    public function getFileStore(): FileStore
    {
        return $this->get(FileStore::class);
    }

    public function getDiffer(): Differ
    {
        return $this->get(Differ::class);
    }

    /**
     * @template T of object
     *
     * @param non-empty-string|class-string<T> $id
     * @param T|(Closure(static): T) $value
     */
    public function cloneWithService(string $id, object $value): self
    {
        $clone = clone $this;

        if ($value instanceof Closure) {
            $clone->offsetSet($id, $value);
        } else {
            $clone->inject($id, $value);
        }

        return $clone;
    }

    public function getNodeDumper(): NodeDumper
    {
        return $this->get(NodeDumper::class);
    }

    private function getStopwatch(): Stopwatch
    {
        return $this->get(Stopwatch::class);
    }

    private function getTimeFormatter(): TimeFormatter
    {
        return $this->get(TimeFormatter::class);
    }

    private function getMemoryFormatter(): MemoryFormatter
    {
        return $this->get(MemoryFormatter::class);
    }

    private function getSchemaConfigurationLoader(): SchemaConfigurationLoader
    {
        return $this->get(SchemaConfigurationLoader::class);
    }

    private function getRootsFileLocator(): RootsFileLocator
    {
        return $this->get(RootsFileLocator::class);
    }

    private function getSchemaConfigurationFileLoader(): SchemaConfigurationFileLoader
    {
        return $this->get(SchemaConfigurationFileLoader::class);
    }

    private function getConfigurationFactory(): ConfigurationFactory
    {
        return $this->get(ConfigurationFactory::class);
    }

    private function getTestFrameworkConfigLocator(): TestFrameworkConfigLocator
    {
        return $this->get(TestFrameworkConfigLocator::class);
    }

    private function getStaticAnalysisConfigLocator(): StaticAnalysisConfigLocator
    {
        return $this->get(StaticAnalysisConfigLocator::class);
    }

    private function getProcessRunner(): ProcessRunner
    {
        $config = $this->getConfiguration();

        return $config->isDryRun
            ? $this->get(DryProcessRunner::class)
            : $this->get(ParallelProcessRunner::class);
    }

    private function getMutantFactory(): MutantFactory
    {
        return $this->get(MutantFactory::class);
    }

    // TODO: maybe worth to rename to `::getTestFrameworkFactory()` to make it a bit less ambiguous.
    private function getFactory(): Factory
    {
        return $this->get(Factory::class);
    }

    private function getStaticAnalysisToolFactory(): StaticAnalysisToolFactory
    {
        return $this->get(StaticAnalysisToolFactory::class);
    }

    private function getJUnitTestExecutionInfoAdder(): JUnitTestExecutionInfoAdder
    {
        return $this->get(JUnitTestExecutionInfoAdder::class);
    }

    private function getPhpUnitXmlCoverageTraceProvider(): PhpUnitXmlCoverageTraceProvider
    {
        return $this->get(PhpUnitXmlCoverageTraceProvider::class);
    }

    private function getIndexXmlCoverageLocator(): IndexXmlCoverageLocator
    {
        return $this->get(IndexXmlCoverageLocator::class);
    }

    private function getProjectDir(): string
    {
        return $this->get(ProjectDirProvider::class)->getProjectDir();
    }

    private function getJUnitReportLocator(): JUnitReportLocator
    {
        return $this->get(JUnitReportLocator::class);
    }

    private function getIndexXmlCoverageParser(): IndexXmlCoverageParser
    {
        return $this->get(IndexXmlCoverageParser::class);
    }

    private function getXmlCoverageParser(): XmlCoverageParser
    {
        return $this->get(XmlCoverageParser::class);
    }

    /**
     * @template T of object
     *
     * @param non-empty-string|class-string<T> $id
     * @param Closure(static): T $value
     */
    private function offsetSet(string $id, callable $value): void
    {
        $this->bind($id, $value);
    }
}
