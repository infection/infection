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

namespace Infection\Tests\Configuration\ConfigurationFactory;

use Exception;
use Fidry\CpuCoreCounter\CpuCoreCounter;
use Fidry\CpuCoreCounter\Finder\DummyCpuCoreFinder;
use Infection\Configuration\ClassifiedPositionalArguments;
use Infection\Configuration\Configuration;
use Infection\Configuration\ConfigurationFactory;
use Infection\Configuration\Entry\Logs;
use Infection\Configuration\Entry\Mago;
use Infection\Configuration\Entry\PhpStan;
use Infection\Configuration\Entry\PhpUnit;
use Infection\Configuration\Entry\Psalm;
use Infection\Configuration\Entry\Source;
use Infection\Configuration\Entry\StrykerConfig;
use Infection\Configuration\PositionalArgumentsClassifier;
use Infection\Configuration\ProjectDirectoryProvider\ProjectDirectoryProvider;
use Infection\Configuration\ResolvedSource;
use Infection\Configuration\Schema\SchemaConfiguration;
use Infection\Configuration\SourceFilter\GitDiffFilter;
use Infection\Configuration\SourceFilter\IncompleteGitDiffFilter;
use Infection\Configuration\SourceFilter\PlainFilter;
use Infection\Configuration\SourceFilter\PositionalArgumentsFilter;
use Infection\Configuration\SourceFilter\SourceFilter;
use Infection\Configuration\SourceSymbol\SourceSymbolSelector;
use Infection\Configuration\SourceSymbol\SourceSymbolSelectorParser;
use Infection\Console\LogVerbosity;
use Infection\Differ\Differ;
use Infection\FileSystem\FileSystem;
use Infection\FileSystem\TmpDirProvider;
use Infection\Framework\Console\Terminal;
use Infection\Mutator\Arithmetic\AssignmentEqual;
use Infection\Mutator\Boolean\EqualIdentical;
use Infection\Mutator\Boolean\TrueValue;
use Infection\Mutator\Boolean\TrueValueConfig;
use Infection\Mutator\IgnoreConfig;
use Infection\Mutator\IgnoreMutator;
use Infection\Mutator\Mutator;
use Infection\Mutator\MutatorParser;
use Infection\Mutator\NoopMutator;
use Infection\Mutator\Removal\MethodCallRemoval;
use Infection\Resource\Processor\CpuCoresCountProvider;
use Infection\StaticAnalysis\StaticAnalysisToolTypes;
use Infection\TestFramework\MapSourceClassToTestStrategy;
use Infection\TestFramework\TestFrameworkTypes;
use Infection\Testing\SingletonContainer;
use Infection\Tests\Configuration\ConfigurationBuilder;
use Infection\Tests\Configuration\Entry\LogsBuilder;
use Infection\Tests\Configuration\ResolvedSourceBuilder;
use Infection\Tests\Configuration\Schema\SchemaConfigurationBuilder;
use Infection\Tests\Fixtures\DummyCiDetector;
use Infection\Tests\Fixtures\Mutator\CustomMutator;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use function str_contains;
use Symfony\Component\Console\Terminal as SymfonyTerminal;
use Symfony\Component\Filesystem\Path;
use function sys_get_temp_dir;

#[Group('integration')]
#[CoversClass(ConfigurationFactory::class)]
final class ConfigurationFactoryTest extends TestCase
{
    private const string GIT_DEFAULT_BASE = 'test/default';

    private const string DEFAULT_PROJECT_DIRECTORY = '/ci/path/to/project';

    /**
     * @var array<string, Mutator>|null
     */
    private static ?array $mutators = null;

    #[Override]
    public static function tearDownAfterClass(): void
    {
        self::$mutators = null;
    }

    #[DataProvider('valueProvider')]
    public function test_it_can_create_a_configuration(
        ConfigurationFactoryScenario $scenario,
    ): void {
        $schema = $scenario->schemaBuilder->build();
        $factory = $this->createConfigurationFactory(
            $scenario->ciDetected,
            $scenario->githubActionsDetected,
            $scenario->resolvedProjectDirectory,
            $scenario->cpuCoresCountProvider,
            $scenario->terminalWidth,
        );

        if ($scenario->expected instanceof Exception) {
            $this->expectExceptionObject($scenario->expected);
        }

        $actual = $factory->create(...$scenario->inputBuilder->build($schema));

        if (!$scenario->expected instanceof Exception) {
            $this->assertEquals(
                $scenario->expected,
                $actual,
            );
        }
    }

    public function test_it_throws_exception_when_not_known_static_analysis_tool_used_as_input(): void
    {
        $schema = new SchemaConfiguration(
            pathname: '/path/to/infection.json',
            timeout: null,
            source: new Source([], []),
            logs: Logs::createEmpty(),
            tmpDir: '',
            phpUnit: new PhpUnit(null, null),
            phpStan: new PhpStan(null, null),
            mago: new Mago(null, null),
            psalm: new Psalm(null, null),
            ignoreMsiWithNoMutations: null,
            minMsi: null,
            minCoveredMsi: null,
            timeoutsAsEscaped: null,
            maxTimeouts: null,
            mutators: [],
            testFramework: TestFrameworkTypes::PHPUNIT,
            bootstrap: null,
            initialTestsPhpOptions: null,
            testFrameworkExtraOptions: null,
            testFrameworkExtraArgs: null,
            staticAnalysisToolOptions: null,
            threads: null,
            dotsPerRow: null,
            staticAnalysisTool: StaticAnalysisToolTypes::PHPSTAN,
            debugTestFrameworkLogFile: null,
        );

        $this->expectExceptionMessage('Expected one of: "phpstan", "mago", "psalm", "debug". Got: "non-supported-static-analysis-tool"');

        $this
            ->createConfigurationFactory(
                ciDetected: false,
                githubActionsDetected: false,
                projectDirectory: self::DEFAULT_PROJECT_DIRECTORY,
                cpuCoresCountProvider: new CpuCoresCountProvider(
                    new CpuCoreCounter([
                        new DummyCpuCoreFinder(1),
                    ]),
                    new NullLogger(),
                ),
            )
            ->create(
                schema: $schema,
                existingCoveragePath: null,
                initialTestsPhpOptions: null,
                skipInitialTests: false,
                logVerbosity: 'none',
                debug: false,
                withUncovered: false,
                noProgress: false,
                forceProgress: false,
                ignoreMsiWithNoMutations: false,
                minMsi: null,
                numberOfShownMutations: 0,
                minCoveredMsi: null,
                timeoutsAsEscaped: false,
                maxTimeouts: null,
                msiPrecision: 2,
                mutatorsInput: '',
                testFramework: TestFrameworkTypes::PHPUNIT,
                testFrameworkExtraOptions: null,
                testFrameworkExtraArgs: null,
                staticAnalysisToolOptions: null,
                sourceFilter: null,
                threadCount: 1,
                dotsPerRow: null,
                dryRun: false,
                useGitHubLogger: false,
                gitlabLogFilePath: null,
                htmlLogFilePath: null,
                textLogFilePath: null,
                summaryJsonLogFilePath: null,
                jsonLogFilePath: null,
                useNoopMutators: false,
                executeOnlyCoveringTestCases: false,
                mapSourceClassToTestStrategy: null,
                projectDirectory: null,
                staticAnalysisTool: 'non-supported-static-analysis-tool',
                mutantIds: [],
            )
        ;
    }

    public static function valueProvider(): iterable
    {
        $defaultLogsBuilder = LogsBuilder::withMinimalTestData()
            ->withUseGitHubAnnotationsLogger(true)
        ;
        $defaultLogs = $defaultLogsBuilder->build();

        $defaultSchema = new SchemaConfiguration(
            pathname: '/path/to/infection.json',
            timeout: null,
            source: new Source([], []),
            logs: Logs::createEmpty(),
            tmpDir: '',
            phpUnit: new PhpUnit(null, null),
            phpStan: new PhpStan(null, null),
            mago: new Mago(null, null),
            psalm: new Psalm(null, null),
            ignoreMsiWithNoMutations: null,
            minMsi: null,
            minCoveredMsi: null,
            timeoutsAsEscaped: null,
            maxTimeouts: null,
            mutators: [],
            testFramework: null,
            bootstrap: null,
            initialTestsPhpOptions: null,
            testFrameworkExtraOptions: null,
            testFrameworkExtraArgs: null,
            staticAnalysisToolOptions: null,
            threads: null,
            dotsPerRow: null,
            staticAnalysisTool: null,
            debugTestFrameworkLogFile: null,
        );
        $defaultSchemaBuilder = SchemaConfigurationBuilder::from($defaultSchema);

        $defaultInputBuilder = new ConfigurationFactoryInputBuilder(
            existingCoveragePath: null,
            initialTestsPhpOptions: null,
            skipInitialTests: false,
            logVerbosity: LogVerbosity::NONE,
            debug: false,
            withUncovered: false,
            noProgress: false,
            forceProgress: false,
            ignoreMsiWithNoMutations: false,
            minMsi: null,
            numberOfShownMutations: 0,
            minCoveredMsi: null,
            timeoutsAsEscaped: false,
            maxTimeouts: null,
            msiPrecision: 2,
            mutatorsInput: '',
            testFramework: null,
            testFrameworkExtraOptions: null,
            testFrameworkExtraArgs: null,
            staticAnalysisToolOptions: null,
            sourceFilter: new IncompleteGitDiffFilter('AM', 'master'),
            threadCount: 1,
            dotsPerRow: null,
            dryRun: false,
            useGitHubLogger: true,
            gitlabLogFilePath: null,
            htmlLogFilePath: null,
            textLogFilePath: null,
            summaryJsonLogFilePath: null,
            jsonLogFilePath: null,
            useNoopMutators: false,
            executeOnlyCoveringTestCases: true,
            mapSourceClassToTestStrategy: MapSourceClassToTestStrategy::SIMPLE,
            projectDirectory: null,
            staticAnalysisTool: null,
            mutantIds: [],
        );

        $defaultConfiguration = new Configuration(
            processTimeout: 10,
            source: ResolvedSource::create(
                new Source(),
                '/path/to',
            ),
            sourceFilter: new SourceFilter(new GitDiffFilter('AM', 'reference(master)'), []),
            classifiedPositionalArguments: new ClassifiedPositionalArguments([], [], []),
            logs: $defaultLogs,
            logVerbosity: LogVerbosity::NONE,
            tmpDir: Path::normalize(sys_get_temp_dir() . '/infection'),
            phpUnit: new PhpUnit('/path/to', null),
            phpStan: new PhpStan('/path/to', null),
            mago: new Mago('/path/to', null),
            psalm: new Psalm('/path/to', null),
            mutators: self::getDefaultMutators(),
            testFramework: TestFrameworkTypes::PHPUNIT,
            bootstrap: null,
            initialTestsPhpOptions: null,
            testFrameworkExtraOptions: '',
            staticAnalysisToolOptions: null,
            coveragePath: Path::normalize(sys_get_temp_dir() . '/infection'),
            skipCoverage: false,
            skipInitialTests: false,
            isDebugEnabled: false,
            withUncovered: false,
            noProgress: false,
            ignoreMsiWithNoMutations: false,
            minMsi: null,
            numberOfShownMutations: 0,
            minCoveredMsi: null,
            timeoutsAsEscaped: false,
            maxTimeouts: null,
            msiPrecision: 2,
            threadCount: 1,
            dotsPerRow: 50,
            isDryRun: false,
            ignoreSourceCodeMutatorsMap: [],
            executeOnlyCoveringTestCases: true,
            mapSourceClassToTestStrategy: MapSourceClassToTestStrategy::SIMPLE,
            projectDirectory: self::DEFAULT_PROJECT_DIRECTORY,
            staticAnalysisTool: null,
            mutantIds: [],
            configurationPathname: '/path/to/infection.json',
            debugTestFrameworkLogFile: Path::normalize(sys_get_temp_dir() . '/infection.debug.jsonl'),
        );
        $defaultConfigurationBuilder = ConfigurationBuilder::from($defaultConfiguration);

        $defaultScenario = ConfigurationFactoryScenario::create(
            ciDetected: false,
            githubActionsDetected: false,
            projectDirectory: self::DEFAULT_PROJECT_DIRECTORY,
            schemaBuilder: $defaultSchemaBuilder,
            inputBuilder: $defaultInputBuilder,
            expected: $defaultConfiguration,
        );

        yield 'minimal' => [$defaultScenario];

        yield 'relative test framework debug log path' => [
            $defaultScenario
                ->withSchema($defaultSchemaBuilder->withDebugTestFrameworkLogFile('var/processes.jsonl'))
                ->withExpected(
                    $defaultConfigurationBuilder
                        ->withDebugTestFrameworkLogFile('/path/to/var/processes.jsonl')
                        ->build(),
                ),
        ];

        yield 'relative debug events log path' => [
            $defaultScenario->forValueForDebugEventsLogFilePath(
                debugEventsLogFilePathInConfig: 'var/debug-events.jsonl',
                expectedDebugEventsLogFilePath: '/path/to/var/debug-events.jsonl',
            ),
        ];

        yield 'absolute debug events log path' => [
            $defaultScenario->forValueForDebugEventsLogFilePath(
                debugEventsLogFilePathInConfig: '/var/debug-events.jsonl',
                expectedDebugEventsLogFilePath: '/var/debug-events.jsonl',
            ),
        ];

        yield 'output stream specified for the debug events log' => [
            $defaultScenario->forValueForDebugEventsLogFilePath(
                debugEventsLogFilePathInConfig: 'php://output',
                expectedDebugEventsLogFilePath: 'php://output',
            ),
        ];

        yield 'absolute HTML log path specified in the config only' => [
            $defaultScenario->forValueForHtmlLogFilePath(
                htmlFileLogPathInConfig: '/path/to/from-config.html',
                htmlFileLogPathFromCliOption: null,
                expectedHtmlFileLogPath: '/path/to/from-config.html',
            ),
        ];

        yield 'relative HTML log path specified in the config only' => [
            $defaultScenario->forValueForHtmlLogFilePath(
                htmlFileLogPathInConfig: 'relative/path/to/from-config.html',
                htmlFileLogPathFromCliOption: null,
                expectedHtmlFileLogPath: '/path/to/relative/path/to/from-config.html',
            ),
        ];

        yield 'different HTML log paths specified in the config and via CLI' => [
            $defaultScenario->forValueForHtmlLogFilePath(
                htmlFileLogPathInConfig: '/from-config.html',
                htmlFileLogPathFromCliOption: '/from-cli.html',
                expectedHtmlFileLogPath: '/from-cli.html',
            ),
        ];

        yield 'path to the HTML log specified via CLI only' => [
            $defaultScenario->forValueForHtmlLogFilePath(
                htmlFileLogPathInConfig: null,
                htmlFileLogPathFromCliOption: '/from-cli.html',
                expectedHtmlFileLogPath: '/from-cli.html',
            ),
        ];

        yield 'no HTML log path specified' => [
            $defaultScenario->forValueForHtmlLogFilePath(
                htmlFileLogPathInConfig: null,
                htmlFileLogPathFromCliOption: null,
                expectedHtmlFileLogPath: null,
            ),
        ];

        yield 'absolute text log path in the config only (filesystem root)' => [
            $defaultScenario
                ->forValueForTextLogFilePath(
                    textFileLogPathInConfig: '/from-config.text',
                    textFileLogPathFromCliOption: null,
                    expectedTextFileLogPath: '/from-config.text',
                ),
        ];

        yield 'absolute text log path in the config only (subdirectory)' => [
            $defaultScenario
                ->forValueForTextLogFilePath(
                    textFileLogPathInConfig: '/path/to/from-config.text',
                    textFileLogPathFromCliOption: null,
                    expectedTextFileLogPath: '/path/to/from-config.text',
                ),
        ];

        yield 'relative text log path specified in the config only' => [
            $defaultScenario
                ->forValueForTextLogFilePath(
                    textFileLogPathInConfig: 'relative/path/to/from-config.text',
                    textFileLogPathFromCliOption: null,
                    expectedTextFileLogPath: '/path/to/relative/path/to/from-config.text',
                ),
        ];

        yield 'output stream specified for the text log in the config only' => [
            $defaultScenario
                ->forValueForTextLogFilePath(
                    textFileLogPathInConfig: 'php://output',
                    textFileLogPathFromCliOption: null,
                    expectedTextFileLogPath: 'php://output',
                ),
        ];

        yield 'different text log paths specified in the config and via CLI' => [
            $defaultScenario
                ->forValueForTextLogFilePath(
                    textFileLogPathInConfig: '/from-config.text',
                    textFileLogPathFromCliOption: '/from-cli.text',
                    expectedTextFileLogPath: '/from-cli.text',
                ),
        ];

        yield 'path to the text log specified via CLI only' => [
            $defaultScenario
                ->forValueForTextLogFilePath(
                    textFileLogPathInConfig: null,
                    textFileLogPathFromCliOption: '/from-cli.text',
                    expectedTextFileLogPath: '/from-cli.text',
                ),
        ];

        yield 'no text log path specified' => [
            $defaultScenario
                ->forValueForTextLogFilePath(
                    textFileLogPathInConfig: null,
                    textFileLogPathFromCliOption: null,
                    expectedTextFileLogPath: null,
                ),
        ];

        yield 'different JSON log paths specified in the config and via CLI' => [
            $defaultScenario->forValueForJsonLogFilePath(
                jsonFileLogPathInConfig: '/from-config.json',
                jsonFileLogPathFromCliOption: '/from-cli.json',
                expectedJsonFileLogPath: '/from-cli.json',
            ),
        ];

        yield 'path to the JSON log specified via CLI only' => [
            $defaultScenario->forValueForJsonLogFilePath(
                jsonFileLogPathInConfig: null,
                jsonFileLogPathFromCliOption: '/from-cli.json',
                expectedJsonFileLogPath: '/from-cli.json',
            ),
        ];

        yield 'relative JSON log path specified in the config only' => [
            $defaultScenario->forValueForJsonLogFilePath(
                jsonFileLogPathInConfig: 'relative/path/to/from-config.json',
                jsonFileLogPathFromCliOption: null,
                expectedJsonFileLogPath: '/path/to/relative/path/to/from-config.json',
            ),
        ];

        yield 'no JSON log path specified' => [
            $defaultScenario->forValueForJsonLogFilePath(
                jsonFileLogPathInConfig: null,
                jsonFileLogPathFromCliOption: null,
                expectedJsonFileLogPath: null,
            ),
        ];

        yield 'no process timeout specified' => [
            $defaultScenario->forValueForTimeout(
                schemaTimeout: null,
                expectedTimeout: 10,
            ),
        ];

        yield 'process timeout specified in the config' => [
            $defaultScenario->forValueForTimeout(
                schemaTimeout: 20,
                expectedTimeout: 20,
            ),
        ];

        yield 'no temporary directory specified' => [
            $defaultScenario->forValueForTmpDir(
                configTmpDir: null,
                expectedTmpDir: Path::normalize(sys_get_temp_dir() . '/infection'),
            ),
        ];

        yield 'empty string as the temporary directory path' => [
            $defaultScenario->forValueForTmpDir(
                configTmpDir: '',
                expectedTmpDir: Path::normalize(sys_get_temp_dir() . '/infection'),
            ),
        ];

        yield 'relative temporary directory path' => [
            $defaultScenario->forValueForTmpDir(
                configTmpDir: 'relative/path/to/tmp',
                expectedTmpDir: '/path/to/relative/path/to/tmp/infection',
            ),
        ];

        yield 'absolute temporary directory path' => [
            $defaultScenario->forValueForTmpDir(
                configTmpDir: '/absolute/path/to/tmp',
                expectedTmpDir: '/absolute/path/to/tmp/infection',
            ),
        ];

        yield 'no existing coverage path' => [
            $defaultScenario->forValueForCoveragePath(
                existingCoveragePath: null,
                expectedSkipCoverage: false,
                expectedCoveragePath: Path::normalize(sys_get_temp_dir() . '/infection'),
            ),
        ];

        yield 'absolute path to existing coverage' => [
            $defaultScenario->forValueForCoveragePath(
                existingCoveragePath: '/path/to/coverage',
                expectedSkipCoverage: true,
                expectedCoveragePath: '/path/to/coverage',
            ),
        ];

        yield 'relative path to existing coverage' => [
            $defaultScenario->forValueForCoveragePath(
                existingCoveragePath: 'relative/path/to/coverage',
                expectedSkipCoverage: true,
                expectedCoveragePath: '/path/to/relative/path/to/coverage',
            ),
        ];

        yield 'relative PHPUnit config directory' => [
            $defaultScenario->forValueForPhpUnitConfigDir(
                phpUnitConfigDir: 'relative/path/to/phpunit/config',
                expectedPhpUnitConfigDir: '/path/to/relative/path/to/phpunit/config',
            ),
        ];

        yield 'absolute PHPUnit config directory' => [
            $defaultScenario->forValueForPhpUnitConfigDir(
                phpUnitConfigDir: '/path/to/phpunit/config',
                expectedPhpUnitConfigDir: '/path/to/phpunit/config',
            ),
        ];

        yield 'no progress preference specified outside CI' => [
            $defaultScenario->forValueForNoProgress(
                ciDetected: false,
                noProgress: false,
                forceProgress: false,
                expectedNoProgress: false,
            ),
        ];

        yield 'no progress preference specified in CI' => [
            $defaultScenario->forValueForNoProgress(
                ciDetected: true,
                noProgress: false,
                forceProgress: false,
                expectedNoProgress: true,
            ),
        ];

        yield 'progress explicitly enabled via CLI in CI' => [
            $defaultScenario->forValueForNoProgress(
                ciDetected: true,
                noProgress: false,
                forceProgress: true,
                expectedNoProgress: false,
            ),
        ];

        yield 'progress explicitly disabled via CLI outside CI' => [
            $defaultScenario->forValueForNoProgress(
                ciDetected: false,
                noProgress: true,
                forceProgress: false,
                expectedNoProgress: true,
            ),
        ];

        yield 'progress explicitly disabled via CLI in CI' => [
            $defaultScenario->forValueForNoProgress(
                ciDetected: true,
                noProgress: true,
                forceProgress: false,
                expectedNoProgress: true,
            ),
        ];

        yield 'outside GitHub Actions with annotations disabled in the config and via CLI' => [
            $defaultScenario->forValueForGithubActionsDetected(
                inputUseGitHubAnnotationsLogger: false,
                githubActionsDetected: false,
                useGitHubAnnotationsLoggerFromSchema: false,
                expectedUseGitHubAnnotationsLogger: false,
            ),
        ];

        yield 'in GitHub Actions with annotations disabled in the config and via CLI' => [
            $defaultScenario->forValueForGithubActionsDetected(
                inputUseGitHubAnnotationsLogger: false,
                githubActionsDetected: true,
                useGitHubAnnotationsLoggerFromSchema: false,
                expectedUseGitHubAnnotationsLogger: false,
            ),
        ];

        yield 'outside GitHub Actions with annotations disabled in the config only' => [
            $defaultScenario->forValueForGithubActionsDetected(
                inputUseGitHubAnnotationsLogger: null,
                githubActionsDetected: false,
                useGitHubAnnotationsLoggerFromSchema: false,
                expectedUseGitHubAnnotationsLogger: false,
            ),
        ];

        yield 'in GitHub Actions with annotations disabled in the config only' => [
            $defaultScenario->forValueForGithubActionsDetected(
                inputUseGitHubAnnotationsLogger: null,
                githubActionsDetected: true,
                useGitHubAnnotationsLoggerFromSchema: false,
                expectedUseGitHubAnnotationsLogger: true,
            ),
        ];

        yield 'outside GitHub Actions with annotations disabled in the config and enabled via CLI' => [
            $defaultScenario->forValueForGithubActionsDetected(
                inputUseGitHubAnnotationsLogger: true,
                githubActionsDetected: false,
                useGitHubAnnotationsLoggerFromSchema: false,
                expectedUseGitHubAnnotationsLogger: true,
            ),
        ];

        yield 'in GitHub Actions with annotations disabled in the config and enabled via CLI' => [
            $defaultScenario->forValueForGithubActionsDetected(
                inputUseGitHubAnnotationsLogger: true,
                githubActionsDetected: true,
                useGitHubAnnotationsLoggerFromSchema: false,
                expectedUseGitHubAnnotationsLogger: true,
            ),
        ];

        yield 'outside GitHub Actions with annotations enabled in the config and disabled via CLI' => [
            $defaultScenario->forValueForGithubActionsDetected(
                inputUseGitHubAnnotationsLogger: false,
                githubActionsDetected: false,
                useGitHubAnnotationsLoggerFromSchema: true,
                expectedUseGitHubAnnotationsLogger: false,
            ),
        ];

        yield 'in GitHub Actions with annotations enabled in the config and disabled via CLI' => [
            $defaultScenario->forValueForGithubActionsDetected(
                inputUseGitHubAnnotationsLogger: false,
                githubActionsDetected: true,
                useGitHubAnnotationsLoggerFromSchema: true,
                expectedUseGitHubAnnotationsLogger: false,
            ),
        ];

        yield 'outside GitHub Actions with annotations enabled in the config only' => [
            $defaultScenario->forValueForGithubActionsDetected(
                inputUseGitHubAnnotationsLogger: null,
                githubActionsDetected: false,
                useGitHubAnnotationsLoggerFromSchema: true,
                expectedUseGitHubAnnotationsLogger: true,
            ),
        ];

        yield 'in GitHub Actions with annotations enabled in the config only' => [
            $defaultScenario->forValueForGithubActionsDetected(
                inputUseGitHubAnnotationsLogger: null,
                githubActionsDetected: true,
                useGitHubAnnotationsLoggerFromSchema: true,
                expectedUseGitHubAnnotationsLogger: true,
            ),
        ];

        yield 'absolute GitLab log path in the config only (filesystem root)' => [
            $defaultScenario->forValueForGitlabLogger(
                gitlabFileLogPathInConfig: '/from-config.json',
                gitlabFileLogPathFromCliOption: null,
                expectedGitlabFileLogPath: '/from-config.json',
            ),
        ];

        yield 'absolute GitLab log path in the config only (subdirectory)' => [
            $defaultScenario->forValueForGitlabLogger(
                gitlabFileLogPathInConfig: '/path/to/from-config.json',
                gitlabFileLogPathFromCliOption: null,
                expectedGitlabFileLogPath: '/path/to/from-config.json',
            ),
        ];

        yield 'relative GitLab log path specified in the config only' => [
            $defaultScenario->forValueForGitlabLogger(
                gitlabFileLogPathInConfig: 'relative/path/to/from-config.json',
                gitlabFileLogPathFromCliOption: null,
                expectedGitlabFileLogPath: '/path/to/relative/path/to/from-config.json',
            ),
        ];

        yield 'different GitLab log paths specified in the config and via CLI' => [
            $defaultScenario->forValueForGitlabLogger(
                gitlabFileLogPathInConfig: '/from-config.json',
                gitlabFileLogPathFromCliOption: '/from-cli.json',
                expectedGitlabFileLogPath: '/from-cli.json',
            ),
        ];

        yield 'path to the GitLab log specified via CLI only' => [
            $defaultScenario->forValueForGitlabLogger(
                gitlabFileLogPathInConfig: null,
                gitlabFileLogPathFromCliOption: '/from-cli.json',
                expectedGitlabFileLogPath: '/from-cli.json',
            ),
        ];

        yield 'no GitLab log path specified' => [
            $defaultScenario->forValueForGitlabLogger(
                gitlabFileLogPathInConfig: null,
                gitlabFileLogPathFromCliOption: null,
                expectedGitlabFileLogPath: null,
            ),
        ];

        yield 'ignoring MSI without mutations enabled via CLI only' => [
            $defaultScenario->forValueForIgnoreMsiWithNoMutations(
                ignoreMsiWithNoMutationsFromSchemaConfiguration: null,
                ignoreMsiWithNoMutationsFromInput: true,
                expectedIgnoreMsiWithNoMutations: true,
            ),
        ];

        yield 'ignoring MSI without mutations disabled via CLI only' => [
            $defaultScenario->forValueForIgnoreMsiWithNoMutations(
                ignoreMsiWithNoMutationsFromSchemaConfiguration: null,
                ignoreMsiWithNoMutationsFromInput: false,
                expectedIgnoreMsiWithNoMutations: false,
            ),
        ];

        yield 'ignoring MSI without mutations enabled in the config only' => [
            $defaultScenario->forValueForIgnoreMsiWithNoMutations(
                ignoreMsiWithNoMutationsFromSchemaConfiguration: true,
                ignoreMsiWithNoMutationsFromInput: null,
                expectedIgnoreMsiWithNoMutations: true,
            ),
        ];

        yield 'ignoring MSI without mutations disabled in the config only' => [
            $defaultScenario->forValueForIgnoreMsiWithNoMutations(
                ignoreMsiWithNoMutationsFromSchemaConfiguration: false,
                ignoreMsiWithNoMutationsFromInput: null,
                expectedIgnoreMsiWithNoMutations: false,
            ),
        ];

        yield 'ignoring MSI without mutations enabled in the config and disabled via CLI' => [
            $defaultScenario->forValueForIgnoreMsiWithNoMutations(
                ignoreMsiWithNoMutationsFromSchemaConfiguration: true,
                ignoreMsiWithNoMutationsFromInput: false,
                expectedIgnoreMsiWithNoMutations: false,
            ),
        ];

        yield 'ignoring MSI without mutations disabled in the config and enabled via CLI' => [
            $defaultScenario->forValueForIgnoreMsiWithNoMutations(
                ignoreMsiWithNoMutationsFromSchemaConfiguration: false,
                ignoreMsiWithNoMutationsFromInput: true,
                expectedIgnoreMsiWithNoMutations: true,
            ),
        ];

        yield 'no minimum MSI specified' => [
            $defaultScenario->forValueForMinMsi(
                minMsiFromSchemaConfiguration: null,
                minMsiFromInput: null,
                expectedMinMsi: null,
            ),
        ];

        yield 'minimum MSI specified in the config only' => [
            $defaultScenario->forValueForMinMsi(
                minMsiFromSchemaConfiguration: 33.3,
                minMsiFromInput: null,
                expectedMinMsi: 33.3,
            ),
        ];

        yield 'minimum MSI specified via CLI only' => [
            $defaultScenario->forValueForMinMsi(
                minMsiFromSchemaConfiguration: null,
                minMsiFromInput: 21.2,
                expectedMinMsi: 21.2,
            ),
        ];

        yield 'different minimum MSI values specified in the config and via CLI' => [
            $defaultScenario->forValueForMinMsi(
                minMsiFromSchemaConfiguration: 33.3,
                minMsiFromInput: 21.2,
                expectedMinMsi: 21.2,
            ),
        ];

        yield 'wide terminal with no limit specified for dots per row' => [
            $defaultScenario->forValueForDotsPerRow(
                dotsPerRowFromSchemaConfiguration: null,
                dotsPerRowFromInput: null,
                terminalWidth: 100,
                expectedDotsPerRow: 50,
            ),
        ];

        yield 'fixed number of dots per row specified in the config only' => [
            $defaultScenario->forValueForDotsPerRow(
                dotsPerRowFromSchemaConfiguration: 80,
                dotsPerRowFromInput: null,
                terminalWidth: 100,
                expectedDotsPerRow: 80,
            ),
        ];

        yield 'more dots per row specified via CLI than fit in the terminal' => [
            $defaultScenario->forValueForDotsPerRow(
                dotsPerRowFromSchemaConfiguration: null,
                dotsPerRowFromInput: 120,
                terminalWidth: 60,
                expectedDotsPerRow: 120,
            ),
        ];

        yield 'different fixed numbers of dots per row specified in the config and via CLI' => [
            $defaultScenario->forValueForDotsPerRow(
                dotsPerRowFromSchemaConfiguration: 80,
                dotsPerRowFromInput: 20,
                terminalWidth: 100,
                expectedDotsPerRow: 20,
            ),
        ];

        yield 'full terminal width for progress dots specified in the config only' => [
            $defaultScenario->forValueForDotsPerRow(
                dotsPerRowFromSchemaConfiguration: 'max',
                dotsPerRowFromInput: null,
                terminalWidth: 100,
                expectedDotsPerRow: 100,
            ),
        ];

        yield 'narrow terminal with no limit specified for dots per row' => [
            $defaultScenario->forValueForDotsPerRow(
                dotsPerRowFromSchemaConfiguration: null,
                dotsPerRowFromInput: null,
                terminalWidth: 30,
                expectedDotsPerRow: 50,
            ),
        ];

        yield 'fixed number of dots per row in the config and full terminal width via CLI' => [
            $defaultScenario->forValueForDotsPerRow(
                dotsPerRowFromSchemaConfiguration: 20,
                dotsPerRowFromInput: 'max',
                terminalWidth: 100,
                expectedDotsPerRow: 100,
            ),
        ];

        yield 'no thread count specified on one core' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: null,
                inputThreadCount: null,
                cpuCoresCount: 1,
                expectedThreadCount: 1,
            ),
        ];

        yield 'no thread count specified on two cores' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: null,
                inputThreadCount: null,
                cpuCoresCount: 2,
                expectedThreadCount: 1,
            ),
        ];

        yield 'no thread count specified on five cores' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: null,
                inputThreadCount: null,
                cpuCoresCount: 5,
                expectedThreadCount: 4,
            ),
        ];

        yield 'no thread count specified on eight cores' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: null,
                inputThreadCount: null,
                cpuCoresCount: 8,
                expectedThreadCount: 6,
            ),
        ];

        yield 'fixed thread count in the config and maximum thread count via CLI on one core' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 4,
                inputThreadCount: 'max',
                cpuCoresCount: 1,
                expectedThreadCount: 1,
            ),
        ];

        yield 'fixed thread count in the config and maximum thread count via CLI on two cores' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 4,
                inputThreadCount: 'max',
                cpuCoresCount: 2,
                expectedThreadCount: 1,
            ),
        ];

        yield 'fixed thread count in the config and maximum thread count via CLI on eight cores' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 4,
                inputThreadCount: 'max',
                cpuCoresCount: 8,
                expectedThreadCount: 7,
            ),
        ];

        yield 'maximum thread count specified in the config only on eight cores' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 'max',
                inputThreadCount: null,
                cpuCoresCount: 8,
                expectedThreadCount: 7,
            ),
        ];

        yield 'fixed thread count in the config and automatic thread count via CLI on one core' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 4,
                inputThreadCount: 'auto',
                cpuCoresCount: 1,
                expectedThreadCount: 1,
            ),
        ];

        yield 'fixed thread count in the config and automatic thread count via CLI on two cores' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 4,
                inputThreadCount: 'auto',
                cpuCoresCount: 2,
                expectedThreadCount: 1,
            ),
        ];

        yield 'maximum thread count in the config and automatic thread count via CLI on eight cores' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 'max',
                inputThreadCount: 'auto',
                cpuCoresCount: 8,
                expectedThreadCount: 6,
            ),
        ];

        yield 'automatic thread count specified in the config only on eight cores' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 'auto',
                inputThreadCount: null,
                cpuCoresCount: 8,
                expectedThreadCount: 6,
            ),
        ];

        yield 'fixed thread count specified in the config only' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 4,
                inputThreadCount: null,
                cpuCoresCount: 1,
                expectedThreadCount: 4,
            ),
        ];

        yield 'fixed thread count specified via CLI only' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: null,
                inputThreadCount: 4,
                cpuCoresCount: 1,
                expectedThreadCount: 4,
            ),
        ];

        yield 'different fixed thread counts specified in the config and via CLI' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 2,
                inputThreadCount: 4,
                cpuCoresCount: 1,
                expectedThreadCount: 4,
            ),
        ];

        yield 'no minimum covered MSI specified' => [
            $defaultScenario->forValueForMinCoveredMsi(
                minCoveredMsiFromSchemaConfiguration: null,
                minCoveredMsiFromInput: null,
                expectedMinCoveredMsi: null,
            ),
        ];

        yield 'minimum covered MSI specified in the config only' => [
            $defaultScenario->forValueForMinCoveredMsi(
                minCoveredMsiFromSchemaConfiguration: 33.3,
                minCoveredMsiFromInput: null,
                expectedMinCoveredMsi: 33.3,
            ),
        ];

        yield 'minimum covered MSI specified via CLI only' => [
            $defaultScenario->forValueForMinCoveredMsi(
                minCoveredMsiFromSchemaConfiguration: null,
                minCoveredMsiFromInput: 21.2,
                expectedMinCoveredMsi: 21.2,
            ),
        ];

        yield 'different minimum covered MSI values specified in the config and via CLI' => [
            $defaultScenario->forValueForMinCoveredMsi(
                minCoveredMsiFromSchemaConfiguration: 33.3,
                minCoveredMsiFromInput: 21.2,
                expectedMinCoveredMsi: 21.2,
            ),
        ];

        yield 'counting timeouts as escaped disabled via CLI only' => [
            $defaultScenario->forValueForTimeoutsAsEscaped(
                timeoutsAsEscapedFromSchemaConfiguration: null,
                timeoutsAsEscapedFromInput: false,
                expectedTimeoutsAsEscaped: false,
            ),
        ];

        yield 'counting timeouts as escaped enabled via CLI only' => [
            $defaultScenario->forValueForTimeoutsAsEscaped(
                timeoutsAsEscapedFromSchemaConfiguration: null,
                timeoutsAsEscapedFromInput: true,
                expectedTimeoutsAsEscaped: true,
            ),
        ];

        yield 'counting timeouts as escaped disabled in the config and via CLI' => [
            $defaultScenario->forValueForTimeoutsAsEscaped(
                timeoutsAsEscapedFromSchemaConfiguration: false,
                timeoutsAsEscapedFromInput: false,
                expectedTimeoutsAsEscaped: false,
            ),
        ];

        yield 'counting timeouts as escaped enabled in the config and disabled via CLI' => [
            $defaultScenario->forValueForTimeoutsAsEscaped(
                timeoutsAsEscapedFromSchemaConfiguration: true,
                timeoutsAsEscapedFromInput: false,
                expectedTimeoutsAsEscaped: true,
            ),
        ];

        yield 'counting timeouts as escaped disabled in the config and enabled via CLI' => [
            $defaultScenario->forValueForTimeoutsAsEscaped(
                timeoutsAsEscapedFromSchemaConfiguration: false,
                timeoutsAsEscapedFromInput: true,
                expectedTimeoutsAsEscaped: true,
            ),
        ];

        yield 'counting timeouts as escaped enabled in the config and via CLI' => [
            $defaultScenario->forValueForTimeoutsAsEscaped(
                timeoutsAsEscapedFromSchemaConfiguration: true,
                timeoutsAsEscapedFromInput: true,
                expectedTimeoutsAsEscaped: true,
            ),
        ];

        yield 'no limit on the number of timeouts specified' => [
            $defaultScenario->forValueForMaxTimeouts(
                maxTimeoutsFromSchemaConfiguration: null,
                maxTimeoutsFromInput: null,
                expectedMaxTimeouts: null,
            ),
        ];

        yield 'limit on the number of timeouts specified in the config only' => [
            $defaultScenario->forValueForMaxTimeouts(
                maxTimeoutsFromSchemaConfiguration: 10,
                maxTimeoutsFromInput: null,
                expectedMaxTimeouts: 10,
            ),
        ];

        yield 'limit on the number of timeouts specified via CLI only' => [
            $defaultScenario->forValueForMaxTimeouts(
                maxTimeoutsFromSchemaConfiguration: null,
                maxTimeoutsFromInput: 5,
                expectedMaxTimeouts: 5,
            ),
        ];

        yield 'different limits on the number of timeouts specified in the config and via CLI' => [
            $defaultScenario->forValueForMaxTimeouts(
                maxTimeoutsFromSchemaConfiguration: 10,
                maxTimeoutsFromInput: 5,
                expectedMaxTimeouts: 5,
            ),
        ];

        yield 'no static analysis tool specified' => [
            $defaultScenario->forValueForStaticAnalysisTool(
                configStaticAnalysisTool: null,
                inputStaticAnalysisTool: null,
                expectedStaticAnalysisTool: null,
            ),
        ];

        yield 'static analysis tool specified in the config only' => [
            $defaultScenario->forValueForStaticAnalysisTool(
                configStaticAnalysisTool: 'phpstan',
                inputStaticAnalysisTool: null,
                expectedStaticAnalysisTool: 'phpstan',
            ),
        ];

        yield 'static analysis tool specified via CLI only' => [
            $defaultScenario->forValueForStaticAnalysisTool(
                configStaticAnalysisTool: null,
                inputStaticAnalysisTool: 'phpstan',
                expectedStaticAnalysisTool: 'phpstan',
            ),
        ];

        yield 'same static analysis tool specified in the config and via CLI' => [
            $defaultScenario->forValueForStaticAnalysisTool(
                configStaticAnalysisTool: 'phpstan',
                inputStaticAnalysisTool: 'phpstan',
                expectedStaticAnalysisTool: 'phpstan',
            ),
        ];

        yield 'no test framework specified' => [
            $defaultScenario->forValueForTestFramework(
                configTestFramework: null,
                inputTestFramework: null,
                expectedTestFramework: 'phpunit',
                expectedTestFrameworkExtraOptions: '',
            ),
        ];

        yield 'test framework specified in the config only' => [
            $defaultScenario->forValueForTestFramework(
                configTestFramework: 'phpspec',
                inputTestFramework: null,
                expectedTestFramework: 'phpspec',
                expectedTestFrameworkExtraOptions: '',
            ),
        ];

        yield 'test framework specified via CLI only' => [
            $defaultScenario->forValueForTestFramework(
                configTestFramework: null,
                inputTestFramework: 'phpspec',
                expectedTestFramework: 'phpspec',
                expectedTestFrameworkExtraOptions: '',
            ),
        ];

        yield 'different test frameworks specified in the config and via CLI' => [
            $defaultScenario->forValueForTestFramework(
                configTestFramework: 'phpunit',
                inputTestFramework: 'phpspec',
                expectedTestFramework: 'phpspec',
                expectedTestFrameworkExtraOptions: '',
            ),
        ];

        yield 'no initial test PHP options specified' => [
            $defaultScenario->forValueForInitialTestsPhpOptions(
                configInitialTestsPhpOptions: null,
                inputInitialTestsPhpOptions: null,
                expectedInitialTestPhpOptions: null,
            ),
        ];

        yield 'initial test PHP options specified in the config only' => [
            $defaultScenario->forValueForInitialTestsPhpOptions(
                configInitialTestsPhpOptions: '-d zend_extension=xdebug.so',
                inputInitialTestsPhpOptions: null,
                expectedInitialTestPhpOptions: '-d zend_extension=xdebug.so',
            ),
        ];

        yield 'initial test PHP options specified via CLI only' => [
            $defaultScenario->forValueForInitialTestsPhpOptions(
                configInitialTestsPhpOptions: null,
                inputInitialTestsPhpOptions: '-d zend_extension=xdebug.so',
                expectedInitialTestPhpOptions: '-d zend_extension=xdebug.so',
            ),
        ];

        yield 'different initial test PHP options specified in the config and via CLI' => [
            $defaultScenario->forValueForInitialTestsPhpOptions(
                configInitialTestsPhpOptions: '-d zend_extension=another_xdebug.so',
                inputInitialTestsPhpOptions: '-d zend_extension=xdebug.so',
                expectedInitialTestPhpOptions: '-d zend_extension=xdebug.so',
            ),
        ];

        yield 'no extra PHPUnit options specified' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                configTestFramework: 'phpunit',
                configTestFrameworkExtraOptions: null,
                inputTestFrameworkExtraOptions: null,
                expectedTestFrameworkExtraOptions: '',
            ),
        ];

        yield 'debugging for PHPUnit enabled in the config only' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                configTestFramework: 'phpunit',
                configTestFrameworkExtraOptions: '--debug',
                inputTestFrameworkExtraOptions: null,
                expectedTestFrameworkExtraOptions: '--debug',
            ),
        ];

        yield 'first of two PHPUnit options missing leading dashes in the config' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                configTestFramework: 'phpunit',
                configTestFrameworkExtraOptions: 'debug --stop-on-failure',
                inputTestFrameworkExtraOptions: null,
                expectedTestFrameworkExtraOptions: '--debug --stop-on-failure',
            ),
        ];

        yield 'debugging for PHPUnit enabled via CLI only' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                configTestFramework: 'phpunit',
                configTestFrameworkExtraOptions: null,
                inputTestFrameworkExtraOptions: '--debug',
                expectedTestFrameworkExtraOptions: '--debug',
            ),
        ];

        yield 'two long PHPUnit options specified via CLI' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                configTestFramework: 'phpunit',
                configTestFrameworkExtraOptions: null,
                inputTestFrameworkExtraOptions: '--debug --stop-on-failure',
                expectedTestFrameworkExtraOptions: '--debug --stop-on-failure',
            ),
        ];

        yield 'both PHPUnit options missing leading dashes via CLI' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                configTestFramework: 'phpunit',
                configTestFrameworkExtraOptions: null,
                inputTestFrameworkExtraOptions: 'debug stop-on-failure',
                expectedTestFrameworkExtraOptions: '--debug stop-on-failure',
            ),
        ];

        yield 'short PHPUnit option followed by other options via CLI' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                configTestFramework: 'phpunit',
                configTestFrameworkExtraOptions: null,
                inputTestFrameworkExtraOptions: '-v debug --stop-on-failure -c phpunit_autoreview',
                // Incorrect current behaviour: the splitter normalises all options to long options.
                expectedTestFrameworkExtraOptions: '--v debug --stop-on-failure -c phpunit_autoreview',
            ),
        ];

        yield 'quoted PHPUnit filter containing spaces via CLI' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                configTestFramework: 'phpunit',
                configTestFrameworkExtraOptions: null,
                inputTestFrameworkExtraOptions: '--filter "a test with spaces"',
                expectedTestFrameworkExtraOptions: '--filter "a test with spaces"',
            ),
        ];

        yield 'different PHPUnit options specified in the config and via CLI' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                configTestFramework: 'phpunit',
                configTestFrameworkExtraOptions: '--stop-on-failure',
                inputTestFrameworkExtraOptions: '--debug',
                expectedTestFrameworkExtraOptions: '--debug',
            ),
        ];

        yield 'debugging for phpspec enabled in the config only' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                configTestFramework: 'phpspec',
                configTestFrameworkExtraOptions: '--debug',
                inputTestFrameworkExtraOptions: null,
                expectedTestFrameworkExtraOptions: '--debug',
            ),
        ];

        yield 'first of two phpspec options missing leading dashes in the config' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                configTestFramework: 'phpspec',
                configTestFrameworkExtraOptions: 'debug --stop-on-failure',
                inputTestFrameworkExtraOptions: null,
                expectedTestFrameworkExtraOptions: 'debug --stop-on-failure',
            ),
        ];

        yield 'first of two phpspec options missing leading dashes via CLI' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                configTestFramework: 'phpspec',
                configTestFrameworkExtraOptions: null,
                inputTestFrameworkExtraOptions: 'debug --stop-on-failure',
                expectedTestFrameworkExtraOptions: 'debug --stop-on-failure',
            ),
        ];

        yield 'both phpspec options missing leading dashes via CLI' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                configTestFramework: 'phpspec',
                configTestFrameworkExtraOptions: null,
                inputTestFrameworkExtraOptions: 'debug stop-on-failure',
                expectedTestFrameworkExtraOptions: 'debug stop-on-failure',
            ),
        ];

        yield 'short phpspec option followed by other options via CLI' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                configTestFramework: 'phpspec',
                configTestFrameworkExtraOptions: null,
                inputTestFrameworkExtraOptions: '-v debug --stop-on-failure -c phpunit_autoreview',
                expectedTestFrameworkExtraOptions: '-v debug --stop-on-failure -c phpunit_autoreview',
            ),
        ];

        yield 'quoted phpspec filter containing spaces via CLI' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                configTestFramework: 'phpspec',
                configTestFrameworkExtraOptions: null,
                inputTestFrameworkExtraOptions: '--filter "a test with spaces"',
                expectedTestFrameworkExtraOptions: '--filter "a test with spaces"',
            ),
        ];

        yield 'no static analysis options specified' => [
            $defaultScenario->forValueForStaticAnalysisToolOptions(
                configStaticAnalysisToolOptions: null,
                inputStaticAnalysisToolOptions: null,
                expectedStaticAnalysisToolOptions: null,
            ),
        ];

        yield 'static analysis options specified in the config only' => [
            $defaultScenario->forValueForStaticAnalysisToolOptions(
                configStaticAnalysisToolOptions: '--memory-limit=-1',
                inputStaticAnalysisToolOptions: null,
                expectedStaticAnalysisToolOptions: '--memory-limit=-1',
            ),
        ];

        yield 'static analysis options specified via CLI only' => [
            $defaultScenario->forValueForStaticAnalysisToolOptions(
                configStaticAnalysisToolOptions: null,
                inputStaticAnalysisToolOptions: '--memory-limit=-1',
                expectedStaticAnalysisToolOptions: '--memory-limit=-1',
            ),
        ];

        yield 'different static analysis options specified in the config and via CLI' => [
            $defaultScenario->forValueForStaticAnalysisToolOptions(
                configStaticAnalysisToolOptions: '--level=max',
                inputStaticAnalysisToolOptions: '--memory-limit=-1',
                expectedStaticAnalysisToolOptions: '--memory-limit=-1',
            ),
        ];

        yield 'test framework key set to "phpunit" in the config' => [
            $defaultScenario->forValueForTestFrameworkKey(
                configTestFramework: 'phpunit',
                inputTestFrameworkExtraOptions: '--debug',
                expectedTestFrameworkExtraOptions: '--debug',
            ),
        ];

        yield 'test framework key set to "phpspec" in the config' => [
            $defaultScenario->forValueForTestFrameworkKey(
                configTestFramework: 'phpspec',
                inputTestFrameworkExtraOptions: '--debug',
                expectedTestFrameworkExtraOptions: '--debug',
            ),
        ];

        yield 'test framework key set to "codeception" in the config' => [
            $defaultScenario->forValueForTestFrameworkKey(
                configTestFramework: 'codeception',
                inputTestFrameworkExtraOptions: '--debug',
                expectedTestFrameworkExtraOptions: '--debug',
            ),
        ];

        yield 'no mutators specified' => [
            $defaultScenario->forValueForMutators(
                configMutators: [],
                inputMutators: '',
                useNoopMutators: false,
                expectedMutators: self::getDefaultMutators(),
            ),
        ];

        yield 'configured mutator with ignore rules in normal mode' => [
            $defaultScenario->forValueForMutators(
                configMutators: [
                    '@default' => false,
                    'MethodCallRemoval' => (object) [
                        'ignore' => [
                            'Infection\FileSystem\Finder\SourceFilesFinder::__construct::63',
                        ],
                    ],
                ],
                inputMutators: '',
                useNoopMutators: false,
                expectedMutators: [
                    'MethodCallRemoval' => new IgnoreMutator(
                        new IgnoreConfig([
                            'Infection\FileSystem\Finder\SourceFilesFinder::__construct::63',
                        ]),
                        new MethodCallRemoval(),
                    ),
                ],
            ),
        ];

        yield 'configured mutator with ignore rules in noop mode' => [
            $defaultScenario->forValueForMutators(
                configMutators: [
                    '@default' => false,
                    'MethodCallRemoval' => (object) [
                        'ignore' => [
                            'Infection\FileSystem\Finder\SourceFilesFinder::__construct::63',
                        ],
                    ],
                ],
                inputMutators: '',
                useNoopMutators: true,
                expectedMutators: [
                    'MethodCallRemoval' => new NoopMutator(new IgnoreMutator(
                        new IgnoreConfig([
                            'Infection\FileSystem\Finder\SourceFilesFinder::__construct::63',
                        ]),
                        new MethodCallRemoval(),
                    )),
                ],
            ),
        ];

        yield 'single source code ignore pattern for a mutator' => [
            $defaultScenario->forValueForIgnoreSourceCodeByRegex(
                configMutators: [
                    '@default' => false,
                    'MethodCallRemoval' => (object) [
                        'ignoreSourceCodeByRegex' => ['Assert::.*'],
                    ],
                ],
                expectedIgnoreSourceCodeMutatorsMap: ['MethodCallRemoval' => ['Assert::.*']],
            ),
        ];

        yield 'duplicate source code ignore patterns for a mutator' => [
            $defaultScenario->forValueForIgnoreSourceCodeByRegex(
                configMutators: [
                    '@default' => false,
                    'MethodCallRemoval' => (object) [
                        'ignoreSourceCodeByRegex' => [
                            'Assert::.*',
                            'Assert::.*',
                            'Test::.*',
                            'Test::.*',
                        ],
                    ],
                ],
                expectedIgnoreSourceCodeMutatorsMap: ['MethodCallRemoval' => ['Assert::.*', 'Test::.*']],
            ),
        ];

        yield 'mutators specified via CLI with a global ignore pattern in the config' => [
            $defaultScenario->forValueForMutators(
                configMutators: [
                    '@default' => true,
                    'global-ignoreSourceCodeByRegex' => ['Assert::.*'],
                    'MethodCallRemoval' => (object) [
                        'ignore' => [
                            'Infection\FileSystem\Finder\SourceFilesFinder::__construct::63',
                        ],
                    ],
                ],
                inputMutators: 'AssignmentEqual,EqualIdentical',
                useNoopMutators: false,
                expectedMutators: [
                    'AssignmentEqual' => new AssignmentEqual(),
                    'EqualIdentical' => new EqualIdentical(),
                ],
                expectedIgnoreSourceCodeMutatorsMap: [
                    'AssignmentEqual' => ['Assert::.*'],
                    'EqualIdentical' => ['Assert::.*'],
                ],
            ),
        ];

        yield 'no source filter' => [
            $defaultScenario
                ->forSourceFilter(
                    sourceFilter: null,
                    expectedSourceFilter: null,
                ),
        ];

        yield 'plain filter with two source files' => [
            $defaultScenario
                ->forSourceFilter(
                    sourceFilter: new PlainFilter([
                        'src/Foo.php',
                        'src/Bar.php',
                    ]),
                    expectedSourceFilter: new PlainFilter([
                        'src/Foo.php',
                        'src/Bar.php',
                    ]),
                ),
        ];

        yield 'no explicit base branch for the Git diff filter' => [
            $defaultScenario
                ->forSourceFilter(
                    sourceFilter: new IncompleteGitDiffFilter('AD', null),
                    expectedSourceFilter: new GitDiffFilter('AD', 'reference(test/default)'),
                ),
        ];

        yield 'relative source directory and exclusions in the config' => [
            $defaultScenario
                ->withSchema(
                    $defaultSchemaBuilder->withSource(
                        new Source(
                            ['src/'],
                            ['vendor/', 'Generated.php'],
                        ),
                    ),
                )
                ->withExpected(
                    $defaultConfigurationBuilder
                        ->withSourceDirectories('/path/to/src')
                        ->withSourceFilesExcludes(
                            'vendor/',
                            'Generated.php',
                        )
                        ->build(),
                ),
        ];

        yield 'positional file in a test directory configured as a source directory' => [
            $defaultScenario
                ->withSchema(
                    $defaultSchemaBuilder->withSource(
                        new Source(
                            ['tests/'],
                            [],
                        ),
                    ),
                )
                ->withInput(
                    $defaultInputBuilder->withSourceFilter(
                        new PositionalArgumentsFilter(['tests/FooTest.php']),
                    ),
                )
                ->withExpected(
                    $defaultConfigurationBuilder
                        ->withSourceDirectories('/path/to/tests')
                        ->withSourceFilter(new PlainFilter(['tests/FooTest.php']))
                        ->withClassifiedPositionalArguments(
                            new ClassifiedPositionalArguments(['tests/FooTest.php'], [], []),
                        )
                        ->build(),
                ),
        ];

        yield 'duplicate positional source paths' => [
            $defaultScenario
                ->withInput(
                    $defaultInputBuilder->withSourceFilter(
                        new PositionalArgumentsFilter(['Foo.php', 'Bar.php', 'Foo.php']),
                    ),
                )
                ->withExpected(
                    $defaultConfigurationBuilder
                        ->withSourceFilter(new PlainFilter(['Foo.php', 'Bar.php']))
                        ->withClassifiedPositionalArguments(
                            new ClassifiedPositionalArguments(
                                ['Foo.php', 'Bar.php', 'Foo.php'],
                                [],
                                [],
                            ),
                        )
                        ->build(),
                ),
        ];

        yield 'positional test paths without other arguments' => [
            $defaultScenario
                ->withInput(
                    $defaultInputBuilder->withSourceFilter(
                        new PositionalArgumentsFilter(['tests/FooTest.php', 'tests/BarTest.php']),
                    ),
                )
                ->withExpected(
                    $defaultConfigurationBuilder
                        ->withSourceFilter(null)
                        ->withTestFrameworkExtraOptions('tests/FooTest.php tests/BarTest.php')
                        ->withClassifiedPositionalArguments(
                            new ClassifiedPositionalArguments(
                                [],
                                ['tests/FooTest.php', 'tests/BarTest.php'],
                                [],
                            ),
                        )
                        ->build(),
                ),
        ];

        yield 'mixed positional source and test paths without symbol selectors' => [
            $defaultScenario
                ->withInput(
                    $defaultInputBuilder->withSourceFilter(
                        new PositionalArgumentsFilter(['Foo.php', 'tests/FooTest.php']),
                    ),
                )
                ->withExpected(
                    $defaultConfigurationBuilder
                        ->withSourceFilter(new PlainFilter(['Foo.php']))
                        ->withTestFrameworkExtraOptions('tests/FooTest.php')
                        ->withClassifiedPositionalArguments(
                            new ClassifiedPositionalArguments(['Foo.php'], ['tests/FooTest.php'], []),
                        )
                        ->build(),
                ),
        ];

        $sourceSelectors = [
            new SourceSymbolSelector('Differ', 'diff'),
            new SourceSymbolSelector('UnifiedDiffOutputBuilder'),
            new SourceSymbolSelector(Differ::class, 'diffToArray'),
            new SourceSymbolSelector('calculateInvoiceTotal'),
            new SourceSymbolSelector('App\Billing\calculateInvoiceTotal'),
            new SourceSymbolSelector('\calculateInvoiceTotal'),
            new SourceSymbolSelector('\App\Billing\calculateInvoiceTotal'),
        ];

        yield 'positional test path with class, method and function selectors' => [
            $defaultScenario
                ->withInput(
                    $defaultInputBuilder->withSourceFilter(
                        new PositionalArgumentsFilter([
                            'tests/FooTest.php',
                            'Differ::diff',
                            'UnifiedDiffOutputBuilder',
                            Differ::class . '::diffToArray',
                            'calculateInvoiceTotal',
                            'App\Billing\calculateInvoiceTotal',
                            '\calculateInvoiceTotal',
                            '\App\Billing\calculateInvoiceTotal',
                        ]),
                    ),
                )
                ->withExpected(
                    $defaultConfigurationBuilder
                        ->withSourceFilter(
                            new PlainFilter([
                                'UnifiedDiffOutputBuilder',
                                'calculateInvoiceTotal',
                            ]),
                        )
                        ->withSourceSymbolSelectors(...$sourceSelectors)
                        ->withTestFrameworkExtraOptions('tests/FooTest.php')
                        ->withClassifiedPositionalArguments(
                            new ClassifiedPositionalArguments(
                                sourcePaths: ['UnifiedDiffOutputBuilder', 'calculateInvoiceTotal'],
                                testPaths: ['tests/FooTest.php'],
                                sourceSelectors: $sourceSelectors,
                            ),
                        )
                        ->build(),
                ),
        ];

        yield 'positional test paths with extra test framework arguments' => [
            $defaultScenario
                ->withInput(
                    $defaultInputBuilder
                        ->withSourceFilter(new PositionalArgumentsFilter(['tests/FooTest.php']))
                        ->withTestFrameworkExtraArgs('--stop-on-failure'),
                )
                ->withExpected(
                    new InvalidArgumentException(
                        'Cannot pass test paths as positional arguments together with the "--test-framework-extra-args" option. Use either form, not both.',
                    ),
                ),
        ];

        yield 'explicit base branch for the Git diff filter' => [
            $defaultScenario
                ->forSourceFilter(
                    sourceFilter: new IncompleteGitDiffFilter('AD', 'upstream/main'),
                    expectedSourceFilter: new GitDiffFilter('AD', 'reference(upstream/main)'),
                ),
        ];

        yield 'absolute project directory specified via CLI only' => [
            $defaultScenario->forProjectDirectory(
                projectDirectoryInput: '/path/to/project',
                resolvedProjectDirectory: null,
                expected: '/path/to/project',
            ),
        ];

        yield 'relative project directory specified via CLI only' => [
            $defaultScenario->forProjectDirectory(
                projectDirectoryInput: 'relative-path/to/project',
                resolvedProjectDirectory: null,
                expected: 'relative-path/to/project',
            ),
        ];

        yield 'project directory supplied by the provider only' => [
            $defaultScenario->forProjectDirectory(
                projectDirectoryInput: null,
                resolvedProjectDirectory: self::DEFAULT_PROJECT_DIRECTORY,
                expected: self::DEFAULT_PROJECT_DIRECTORY,
            ),
        ];

        yield 'no project directory supplied by the provider or via CLI' => [
            $defaultScenario->forProjectDirectory(
                projectDirectoryInput: null,
                resolvedProjectDirectory: null,
                expected: new InvalidArgumentException(
                    'Could not resolve the project directory.',
                ),
            ),
        ];

        yield 'different project directories supplied by the provider and via CLI' => [
            $defaultScenario->forProjectDirectory(
                projectDirectoryInput: '/path/to/project',
                resolvedProjectDirectory: self::DEFAULT_PROJECT_DIRECTORY,
                expected: '/path/to/project',
            ),
        ];

        yield 'complete' => [
            ConfigurationFactoryScenario::create(
                ciDetected: false,
                githubActionsDetected: false,
                projectDirectory: self::DEFAULT_PROJECT_DIRECTORY,
                schemaBuilder: SchemaConfigurationBuilder::withMinimalTestData()
                    ->withTimeout(10.0)
                    ->withSource(new Source(['src/'], ['vendor/']))
                    ->withLogs(
                        LogsBuilder::withCompleteTestData()
                            ->withTextLogFilePath('/text.log')
                            ->withHtmlLogFilePath('/report.html')
                            ->withSummaryLogFilePath('/summary.log')
                            ->withJsonLogFilePath('/json.log')
                            ->withGitlabLogFilePath('/gitlab.log')
                            ->withDebugLogFilePath('/debug.log')
                            ->withPerMutatorFilePath('/mutator.log')
                            ->withUseGitHubAnnotationsLogger(true)
                            ->withStrykerConfig(StrykerConfig::forFullReport('master'))
                            ->withSummaryJsonLogFilePath('/summary.json')
                            ->withDebugEventsLogFilePath('/debug-events.jsonl')
                            ->build(),
                    )
                    ->withTmpDir('config/tmp')
                    ->withPhpUnit(new PhpUnit('config/phpunit-dir', '/path/to/config/phpunit'))
                    ->withPhpStan(new PhpStan('config/phpstan-dir', '/path/to/bin/phpstan'))
                    ->withMago(new Mago('config/mago-dir', '/path/to/bin/mago'))
                    ->withPsalm(new Psalm('config/psalm-dir', '/path/to/bin/psalm'))
                    ->withMutators(['@default' => true])
                    ->withTestFramework('phpunit')
                    ->withBootstrap(__DIR__ . '/../../Fixtures/Files/bootstrap/bootstrap.php')
                    ->withInitialTestsPhpOptions('-d zend_extension=wrong_xdebug.so')
                    ->withTestFrameworkExtraOptions('--debug')
                    ->withStaticAnalysisToolOptions('--memory-limit=-1')
                    ->withThreads('max')
                    ->withStaticAnalysisTool('phpstan'),
                inputBuilder: new ConfigurationFactoryInputBuilder(
                    existingCoveragePath: 'dist/coverage',
                    initialTestsPhpOptions: '-d zend_extension=xdebug.so',
                    skipInitialTests: false,
                    logVerbosity: LogVerbosity::NONE,
                    debug: true,
                    withUncovered: true,
                    noProgress: true,
                    forceProgress: false,
                    ignoreMsiWithNoMutations: true,
                    minMsi: 72.3,
                    numberOfShownMutations: 20,
                    minCoveredMsi: 81.5,
                    timeoutsAsEscaped: false,
                    maxTimeouts: null,
                    msiPrecision: 2,
                    mutatorsInput: 'TrueValue',
                    testFramework: 'phpspec',
                    testFrameworkExtraOptions: '--stop-on-failure',
                    testFrameworkExtraArgs: null,
                    staticAnalysisToolOptions: null,
                    sourceFilter: new PlainFilter([
                        'src/Foo.php',
                        'src/Bar.php',
                    ]),
                    threadCount: 4,
                    dotsPerRow: null,
                    dryRun: true,
                    useGitHubLogger: false,
                    gitlabLogFilePath: null,
                    htmlLogFilePath: null,
                    textLogFilePath: null,
                    summaryJsonLogFilePath: null,
                    jsonLogFilePath: null,
                    useNoopMutators: false,
                    executeOnlyCoveringTestCases: false,
                    mapSourceClassToTestStrategy: MapSourceClassToTestStrategy::SIMPLE,
                    projectDirectory: '/path/to/project',
                    staticAnalysisTool: StaticAnalysisToolTypes::PHPSTAN,
                    mutantIds: ['h4sh'],
                ),
                expected: ConfigurationBuilder::withMinimalTestData()
                    ->withConfigPathname('/path/to/infection.json')
                    ->withTimeout(10)
                    ->withSource(
                        ResolvedSourceBuilder::withMinimalTestData()
                            ->withDirectories('/path/to/src')
                            ->withExcludes('vendor/')
                            ->withBasePath('/path/to')
                            ->build(),
                    )
                    ->withSourceFilter(
                        new PlainFilter([
                            'src/Foo.php',
                            'src/Bar.php',
                        ]),
                    )
                    ->withLogs(
                        LogsBuilder::withMinimalTestData()
                            ->withTextLogFilePath('/text.log')
                            ->withHtmlLogFilePath('/report.html')
                            ->withSummaryLogFilePath('/summary.log')
                            ->withJsonLogFilePath('/json.log')
                            ->withGitlabLogFilePath('/gitlab.log')
                            ->withDebugLogFilePath('/debug.log')
                            ->withPerMutatorFilePath('/mutator.log')
                            ->withUseGitHubAnnotationsLogger(false)
                            ->withStrykerConfig(StrykerConfig::forFullReport('master'))
                            ->withSummaryJsonLogFilePath('/summary.json')
                            ->withDebugEventsLogFilePath('/debug-events.jsonl')
                            ->build(),
                    )
                    ->withLogVerbosity(LogVerbosity::NONE)
                    ->withTmpDir('/path/to/config/tmp/infection')
                    ->withDebugTestFrameworkLogFile('/path/to/config/tmp/infection.debug.jsonl')
                    ->withPhpUnit(new PhpUnit('/path/to/config/phpunit-dir', '/path/to/config/phpunit'))
                    ->withPhpStan(new PhpStan('/path/to/config/phpstan-dir', '/path/to/bin/phpstan'))
                    ->withMago(new Mago('/path/to/config/mago-dir', '/path/to/bin/mago'))
                    ->withPsalm(new Psalm('/path/to/config/psalm-dir', '/path/to/bin/psalm'))
                    ->withMutators([
                        'TrueValue' => new TrueValue(new TrueValueConfig([])),
                    ])
                    ->withTestFramework('phpspec')
                    ->withBootstrap(__DIR__ . '/../../Fixtures/Files/bootstrap/bootstrap.php')
                    ->withInitialTestsPhpOptions('-d zend_extension=xdebug.so')
                    ->withSkipInitialTests(false)
                    ->withTestFrameworkExtraOptions('--stop-on-failure')
                    ->withStaticAnalysisToolOptions('--memory-limit=-1')
                    ->withCoveragePath('/path/to/dist/coverage')
                    ->withSkipCoverage(true)
                    ->withDebug(true)
                    ->withUncovered(true)
                    ->withNoProgress(true)
                    ->withIgnoreMsiWithNoMutations(true)
                    ->withMinMsi(72.3)
                    ->withNumberOfShownMutations(20)
                    ->withMinCoveredMsi(81.5)
                    ->withMsiPrecision(2)
                    ->withThreadCount(4)
                    ->withDryRun(true)
                    ->withIgnoreSourceCodeMutatorsMap([])
                    ->withExecuteOnlyCoveringTestCases(false)
                    ->withMapSourceClassToTestStrategy(MapSourceClassToTestStrategy::SIMPLE)
                    ->withProjectDirectory('/path/to/project')
                    ->withStaticAnalysisTool(StaticAnalysisToolTypes::PHPSTAN)
                    ->withMutantIds(['h4sh'])
                    ->build(),
            ),
        ];

        yield 'custom mutator with bootstrap file' => [
            $defaultScenario
                ->withSchema(
                    $defaultSchemaBuilder
                        ->withLogs(LogsBuilder::withMinimalTestData()->build())
                        ->withTmpDir('')
                        ->withMutators(['@default' => false, 'CustomMutator' => true])
                        ->withBootstrap(__DIR__ . '/../../Fixtures/Files/bootstrap/bootstrap.php'),
                )
                ->withInput(
                    $defaultInputBuilder
                        ->withUseGitHubLogger(false),
                )
                ->withExpected(
                    $defaultConfigurationBuilder
                        ->withLogs(Logs::createEmpty())
                        ->withMutators([
                            'CustomMutator' => new CustomMutator(),
                        ])
                        ->withBootstrap(__DIR__ . '/../../Fixtures/Files/bootstrap/bootstrap.php')
                        ->build(),
                ),
        ];
    }

    /**
     * @return array<string, Mutator>
     */
    private static function getDefaultMutators(): array
    {
        self::$mutators ??= SingletonContainer::getContainer()
            ->getMutatorFactory()
            ->create(
                SingletonContainer::getContainer()
                    ->getMutatorResolver()
                    ->resolve(['@default' => true]),
                false,
            )
        ;

        return self::$mutators;
    }

    /**
     * @param non-empty-string|null $projectDirectory
     */
    private function createConfigurationFactory(
        bool $ciDetected,
        bool $githubActionsDetected,
        ?string $projectDirectory,
        CpuCoresCountProvider $cpuCoresCountProvider,
        int $terminalWidth = 100,
    ): ConfigurationFactory {
        $terminal = $this->createStub(SymfonyTerminal::class);
        $terminal->method('getWidth')->willReturn($terminalWidth);

        $projectDirectoryProviderStub = $this->createStub(ProjectDirectoryProvider::class);
        $projectDirectoryProviderStub
            ->method('provide')
            ->willReturn($projectDirectory)
        ;

        // Report paths living under a "tests" directory as existing on disk so that the
        // positional-paths scenarios can classify them as test paths, while bare values
        // such as "Foo.php" stay unreadable and fall back to the source-filter heuristic.
        $isTestPath = static fn (string $filename): bool => str_contains($filename, '/tests/');
        $fileSystem = $this->createStub(FileSystem::class);
        $fileSystem->method('isReadableFile')->willReturnCallback($isTestPath);
        $fileSystem->method('isReadableDirectory')->willReturnCallback($isTestPath);
        $fileSystem->method('realPath')->willReturnArgument(0);

        return new ConfigurationFactory(
            new TmpDirProvider(),
            SingletonContainer::getContainer()->getMutatorResolver(),
            SingletonContainer::getContainer()->getMutatorFactory(),
            new MutatorParser(),
            new DummyCiDetector($ciDetected, $githubActionsDetected),
            new ConfigurationFactoryGit(
                self::GIT_DEFAULT_BASE,
            ),
            $projectDirectoryProviderStub,
            $cpuCoresCountProvider,
            new PositionalArgumentsClassifier($fileSystem, new SourceSymbolSelectorParser()),
            new FileSystem(),
            new Terminal($terminal),
        );
    }
}
