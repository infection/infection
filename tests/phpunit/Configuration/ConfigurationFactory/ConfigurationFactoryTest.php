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

        $this->expectExceptionMessage('Expected one of: "phpstan", "mago", "debug". Got: "non-supported-static-analysis-tool"');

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

        yield 'relative debug log file path' => [
            $defaultScenario
                ->withSchema($defaultSchemaBuilder->withDebugTestFrameworkLogFile('var/processes.jsonl'))
                ->withExpected(
                    $defaultConfigurationBuilder
                        ->withDebugTestFrameworkLogFile('/path/to/var/processes.jsonl')
                        ->build(),
                ),
        ];

        yield 'debug events relative path' => [
            $defaultScenario->forValueForDebugEventsLogFilePath(
                'var/debug-events.jsonl',
                '/path/to/var/debug-events.jsonl',
            ),
        ];

        yield 'debug events absolute path' => [
            $defaultScenario->forValueForDebugEventsLogFilePath(
                '/var/debug-events.jsonl',
                '/var/debug-events.jsonl',
            ),
        ];

        yield 'debug events output stream' => [
            $defaultScenario->forValueForDebugEventsLogFilePath(
                'php://output',
                'php://output',
            ),
        ];

        yield 'null html file log path' => [
            $defaultScenario->forValueForHtmlLogFilePath(
                '/path/to/from-config.html',
                null,
                '/path/to/from-config.html',
            ),
        ];

        yield 'absolute html file log path' => [
            $defaultScenario->forValueForHtmlLogFilePath(
                '/path/to/from-config.html',
                null,
                '/path/to/from-config.html',
            ),
        ];

        yield 'relative html file log path' => [
            $defaultScenario->forValueForHtmlLogFilePath(
                'relative/path/to/from-config.html',
                null,
                '/path/to/relative/path/to/from-config.html',
            ),
        ];

        yield 'override html file log path from CLI option with existing path from config file' => [
            $defaultScenario->forValueForHtmlLogFilePath(
                '/from-config.html',
                '/from-cli.html',
                '/from-cli.html',
            ),
        ];

        yield 'set html file log path from CLI option when config file has no setting' => [
            $defaultScenario->forValueForHtmlLogFilePath(
                null,
                '/from-cli.html',
                '/from-cli.html',
            ),
        ];

        yield 'null html file log path in config and CLI' => [
            $defaultScenario->forValueForHtmlLogFilePath(
                null,
                null,
                null,
            ),
        ];

        yield 'null text file log path with existing path from config file' => [
            $defaultScenario
                ->forValueForTextLogFilePath(
                    '/from-config.text',
                    null,
                    '/from-config.text',
                ),
        ];

        yield 'absolute text file log path' => [
            $defaultScenario
                ->forValueForTextLogFilePath(
                    '/path/to/from-config.text',
                    null,
                    '/path/to/from-config.text',
                ),
        ];

        yield 'relative text file log path' => [
            $defaultScenario
                ->forValueForTextLogFilePath(
                    'relative/path/to/from-config.text',
                    null,
                    '/path/to/relative/path/to/from-config.text',
                ),
        ];

        yield 'PHP output stream text file log path' => [
            $defaultScenario
                ->forValueForTextLogFilePath(
                    'php://output',
                    null,
                    'php://output',
                ),
        ];

        yield 'override text file log path from CLI option with existing path from config file' => [
            $defaultScenario
                ->forValueForTextLogFilePath(
                    '/from-config.text',
                    '/from-cli.text',
                    '/from-cli.text',
                ),
        ];

        yield 'set text file log path from CLI option when config file has no setting' => [
            $defaultScenario
                ->forValueForTextLogFilePath(
                    null,
                    '/from-cli.text',
                    '/from-cli.text',
                ),
        ];

        yield 'null text file log path in config and CLI' => [
            $defaultScenario
                ->forValueForTextLogFilePath(
                    null,
                    null,
                    null,
                ),
        ];

        yield 'override JSON file log path from CLI option with existing path from config file' => [
            $defaultScenario->forValueForJsonLogFilePath(
                '/from-config.json',
                '/from-cli.json',
                '/from-cli.json',
            ),
        ];

        yield 'set JSON file log path from CLI option when config file has no setting' => [
            $defaultScenario->forValueForJsonLogFilePath(
                null,
                '/from-cli.json',
                '/from-cli.json',
            ),
        ];

        yield 'relative JSON file log path' => [
            $defaultScenario->forValueForJsonLogFilePath(
                'relative/path/to/from-config.json',
                null,
                '/path/to/relative/path/to/from-config.json',
            ),
        ];

        yield 'null JSON file log path in config and CLI' => [
            $defaultScenario->forValueForJsonLogFilePath(
                null,
                null,
                null,
            ),
        ];

        yield 'null timeout' => [
            $defaultScenario->forValueForTimeout(
                null,
                10,
            ),
        ];

        yield 'config timeout' => [
            $defaultScenario->forValueForTimeout(
                20,
                20,
            ),
        ];

        yield 'null tmp dir' => [
            $defaultScenario->forValueForTmpDir(
                null,
                Path::normalize(sys_get_temp_dir() . '/infection'),
            ),
        ];

        yield 'empty tmp dir' => [
            $defaultScenario->forValueForTmpDir(
                '',
                Path::normalize(sys_get_temp_dir() . '/infection'),
            ),
        ];

        yield 'relative tmp dir path' => [
            $defaultScenario->forValueForTmpDir(
                'relative/path/to/tmp',
                '/path/to/relative/path/to/tmp/infection',
            ),
        ];

        yield 'absolute tmp dir path' => [
            $defaultScenario->forValueForTmpDir(
                '/absolute/path/to/tmp',
                '/absolute/path/to/tmp/infection',
            ),
        ];

        yield 'no existing base path for code coverage' => [
            $defaultScenario->forValueForCoveragePath(
                null,
                false,
                Path::normalize(sys_get_temp_dir() . '/infection'),
            ),
        ];

        yield 'absolute base path for code coverage' => [
            $defaultScenario->forValueForCoveragePath(
                '/path/to/coverage',
                true,
                '/path/to/coverage',
            ),
        ];

        yield 'relative base path for code coverage' => [
            $defaultScenario->forValueForCoveragePath(
                'relative/path/to/coverage',
                true,
                '/path/to/relative/path/to/coverage',
            ),
        ];

        yield 'no PHPUnit config dir' => [
            $defaultScenario->forValueForPhpUnitConfigDir(
                'relative/path/to/phpunit/config',
                '/path/to/relative/path/to/phpunit/config',
            ),
        ];

        yield 'relative PHPUnit config dir' => [
            $defaultScenario->forValueForPhpUnitConfigDir(
                'relative/path/to/phpunit/config',
                '/path/to/relative/path/to/phpunit/config',
            ),
        ];

        yield 'absolute PHPUnit config dir' => [
            $defaultScenario->forValueForPhpUnitConfigDir(
                '/path/to/phpunit/config',
                '/path/to/phpunit/config',
            ),
        ];

        yield 'progress in non-CI environment' => [
            $defaultScenario->forValueForNoProgress(
                false,
                false,
                false,
            ),
        ];

        yield 'progress in CI environment' => [
            $defaultScenario->forValueForNoProgress(
                true,
                false,
                true,
            ),
        ];

        yield 'forced progress in CI environment' => [
            $defaultScenario->forValueForNoProgress(
                ciDetected: true,
                noProgress: false,
                expectedNoProgress: false,
                forceProgress: true,
            ),
        ];

        yield 'no progress in non-CI environment' => [
            $defaultScenario->forValueForNoProgress(
                false,
                true,
                true,
            ),
        ];

        yield 'no progress in CI environment' => [
            $defaultScenario->forValueForNoProgress(
                true,
                true,
                true,
            ),
        ];

        yield 'Github Actions annotation disabled, not logged in non-Github Actions environment' => [
            $defaultScenario->forValueForGithubActionsDetected(
                false,
                false,
                false,
                false,
            ),
        ];

        yield 'Github Actions annotation disabled, not logged in Github Actions environment' => [
            $defaultScenario->forValueForGithubActionsDetected(
                false,
                true,
                false,
                false,
            ),
        ];

        yield 'Github Actions annotation not provided, not logged in non-Github Actions environment' => [
            $defaultScenario->forValueForGithubActionsDetected(
                null,
                false,
                false,
                false,
            ),
        ];

        yield 'Github Actions annotation not provided, logged in Github Actions environment' => [
            $defaultScenario->forValueForGithubActionsDetected(
                null,
                true,
                false,
                true,
            ),
        ];

        yield 'Github Actions annotation enabled, logged in non-Github Actions environment' => [
            $defaultScenario->forValueForGithubActionsDetected(
                true,
                false,
                false,
                true,
            ),
        ];

        yield 'Github Actions annotation enabled, logged in Github Actions environment' => [
            $defaultScenario->forValueForGithubActionsDetected(
                true,
                true,
                false,
                true,
            ),
        ];

        yield 'CLI disables GitHub annotations enabled in the config outside GitHub Actions' => [
            $defaultScenario->forValueForGithubActionsDetected(
                inputUseGitHubAnnotationsLogger: false,
                githubActionsDetected: false,
                useGitHubAnnotationsLoggerFromSchema: true,
                expectedUseGitHubAnnotationsLogger: false,
            ),
        ];

        yield 'CLI disables GitHub annotations enabled in the config in GitHub Actions' => [
            $defaultScenario->forValueForGithubActionsDetected(
                inputUseGitHubAnnotationsLogger: false,
                githubActionsDetected: true,
                useGitHubAnnotationsLoggerFromSchema: true,
                expectedUseGitHubAnnotationsLogger: false,
            ),
        ];

        yield 'Config enables GitHub annotations outside GitHub Actions' => [
            $defaultScenario->forValueForGithubActionsDetected(
                inputUseGitHubAnnotationsLogger: null,
                githubActionsDetected: false,
                useGitHubAnnotationsLoggerFromSchema: true,
                expectedUseGitHubAnnotationsLogger: true,
            ),
        ];

        yield 'Config enables GitHub annotations in GitHub Actions' => [
            $defaultScenario->forValueForGithubActionsDetected(
                inputUseGitHubAnnotationsLogger: null,
                githubActionsDetected: true,
                useGitHubAnnotationsLoggerFromSchema: true,
                expectedUseGitHubAnnotationsLogger: true,
            ),
        ];

        yield 'null GitLab file log path with existing path from config file' => [
            $defaultScenario->forValueForGitlabLogger(
                '/from-config.json',
                null,
                '/from-config.json',
            ),
        ];

        yield 'absolute GitLab file log path' => [
            $defaultScenario->forValueForGitlabLogger(
                '/path/to/from-config.json',
                null,
                '/path/to/from-config.json',
            ),
        ];

        yield 'relative GitLab file log path' => [
            $defaultScenario->forValueForGitlabLogger(
                'relative/path/to/from-config.json',
                null,
                '/path/to/relative/path/to/from-config.json',
            ),
        ];

        yield 'override GitLab file log path from CLI option with existing path from config file' => [
            $defaultScenario->forValueForGitlabLogger(
                '/from-config.json',
                '/from-cli.json',
                '/from-cli.json',
            ),
        ];

        yield 'set GitLab file log path from CLI option when config file has no setting' => [
            $defaultScenario->forValueForGitlabLogger(
                null,
                '/from-cli.json',
                '/from-cli.json',
            ),
        ];

        yield 'null GitLab file log path in config and CLI' => [
            $defaultScenario->forValueForGitlabLogger(
                null,
                null,
                null,
            ),
        ];

        yield 'ignoreMsiWithNoMutations not specified in schema and true in input' => [
            $defaultScenario->forValueForIgnoreMsiWithNoMutations(
                null,
                true,
                true,
            ),
        ];

        yield 'ignoreMsiWithNoMutations not specified in schema and false in input' => [
            $defaultScenario->forValueForIgnoreMsiWithNoMutations(
                null,
                false,
                false,
            ),
        ];

        yield 'ignoreMsiWithNoMutations true in schema and not specified in input' => [
            $defaultScenario->forValueForIgnoreMsiWithNoMutations(
                true,
                null,
                true,
            ),
        ];

        yield 'ignoreMsiWithNoMutations false in schema and not specified in input' => [
            $defaultScenario->forValueForIgnoreMsiWithNoMutations(
                false,
                null,
                false,
            ),
        ];

        yield 'ignoreMsiWithNoMutations true in schema and false in input' => [
            $defaultScenario->forValueForIgnoreMsiWithNoMutations(
                true,
                false,
                false,
            ),
        ];

        yield 'ignoreMsiWithNoMutations false in schema and true in input' => [
            $defaultScenario->forValueForIgnoreMsiWithNoMutations(
                false,
                true,
                true,
            ),
        ];

        yield 'minMsi not specified in schema and not specified in input' => [
            $defaultScenario->forValueForMinMsi(
                null,
                null,
                null,
            ),
        ];

        yield 'minMsi specified in schema and not specified in input' => [
            $defaultScenario->forValueForMinMsi(
                33.3,
                null,
                33.3,
            ),
        ];

        yield 'minMsi not specified in schema and specified in input' => [
            $defaultScenario->forValueForMinMsi(
                null,
                21.2,
                21.2,
            ),
        ];

        yield 'minMsi specified in schema and specified in input' => [
            $defaultScenario->forValueForMinMsi(
                33.3,
                21.2,
                21.2,
            ),
        ];

        yield 'dotsPerRow not specified in schema and not specified in input' => [
            $defaultScenario->forValueForDotsPerRow(
                dotsPerRowFromSchemaConfiguration: null,
                dotsPerRowFromInput: null,
                terminalWidth: 100,
                expectedDotsPerRow: 50,
            ),
        ];

        yield 'dotsPerRow specified in schema and not specified in input' => [
            $defaultScenario->forValueForDotsPerRow(
                dotsPerRowFromSchemaConfiguration: 80,
                dotsPerRowFromInput: null,
                terminalWidth: 100,
                expectedDotsPerRow: 80,
            ),
        ];

        yield 'a numeric dotsPerRow from input can exceed the terminal width' => [
            $defaultScenario->forValueForDotsPerRow(
                dotsPerRowFromSchemaConfiguration: null,
                dotsPerRowFromInput: 120,
                terminalWidth: 60,
                expectedDotsPerRow: 120,
            ),
        ];

        yield 'dotsPerRow specified in schema and specified in input' => [
            $defaultScenario->forValueForDotsPerRow(
                dotsPerRowFromSchemaConfiguration: 80,
                dotsPerRowFromInput: 20,
                terminalWidth: 100,
                expectedDotsPerRow: 20,
            ),
        ];

        yield 'dotsPerRow set to max in schema' => [
            $defaultScenario->forValueForDotsPerRow(
                dotsPerRowFromSchemaConfiguration: 'max',
                dotsPerRowFromInput: null,
                terminalWidth: 100,
                expectedDotsPerRow: 100,
            ),
        ];

        yield 'the default dotsPerRow remains 50 on a narrow terminal' => [
            $defaultScenario->forValueForDotsPerRow(
                dotsPerRowFromSchemaConfiguration: null,
                dotsPerRowFromInput: null,
                terminalWidth: 30,
                expectedDotsPerRow: 50,
            ),
        ];

        yield 'max in input overrides a numeric limit in the schema' => [
            $defaultScenario->forValueForDotsPerRow(
                dotsPerRowFromSchemaConfiguration: 20,
                dotsPerRowFromInput: 'max',
                terminalWidth: 100,
                expectedDotsPerRow: 100,
            ),
        ];

        yield 'thread count not specified in schema and not specified in input, auto-detected from 1 CPU core stays at minimum of 1' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: null,
                inputThreadCount: null,
                expectedThreadCount: 1,
                cpuCoresCount: 1,
            ),
        ];

        yield 'thread count not specified in schema and not specified in input, auto-detected from 2 CPU cores is 1' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: null,
                inputThreadCount: null,
                expectedThreadCount: 1,
                cpuCoresCount: 2,
            ),
        ];

        yield 'thread count not specified in schema and not specified in input, 80% of 5 CPU cores is 4' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: null,
                inputThreadCount: null,
                expectedThreadCount: 4,
                cpuCoresCount: 5,
            ),
        ];

        yield 'thread count not specified in schema and not specified in input, 80% of 8 CPU cores rounds down to 6' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: null,
                inputThreadCount: null,
                expectedThreadCount: 6,
                cpuCoresCount: 8,
            ),
        ];

        yield 'max thread count in input with 1 CPU core overrides schema' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 4,
                inputThreadCount: 'max',
                expectedThreadCount: 1,
                cpuCoresCount: 1,
            ),
        ];

        yield 'max thread count in input with 2 CPU cores overrides schema' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 4,
                inputThreadCount: 'max',
                expectedThreadCount: 1,
                cpuCoresCount: 2,
            ),
        ];

        yield 'max thread count in input with 8 CPU cores overrides schema' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 4,
                inputThreadCount: 'max',
                expectedThreadCount: 7,
                cpuCoresCount: 8,
            ),
        ];

        yield 'max thread count in schema with 8 CPU cores is 7' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 'max',
                inputThreadCount: null,
                expectedThreadCount: 7,
                cpuCoresCount: 8,
            ),
        ];

        yield 'auto thread count in input with 1 CPU core overrides schema' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 4,
                inputThreadCount: 'auto',
                expectedThreadCount: 1,
                cpuCoresCount: 1,
            ),
        ];

        yield 'auto thread count in input with 2 CPU cores overrides schema' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 4,
                inputThreadCount: 'auto',
                expectedThreadCount: 1,
                cpuCoresCount: 2,
            ),
        ];

        yield 'auto thread count in input with 8 CPU cores overrides schema' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 'max',
                inputThreadCount: 'auto',
                expectedThreadCount: 6,
                cpuCoresCount: 8,
            ),
        ];

        yield 'auto thread count in schema with 8 CPU cores is 6' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 'auto',
                inputThreadCount: null,
                expectedThreadCount: 6,
                cpuCoresCount: 8,
            ),
        ];

        yield 'thread count specified in schema and not specified in input' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 4,
                inputThreadCount: null,
                expectedThreadCount: 4,
            ),
        ];

        yield 'thread count not specified in schema and specified in input' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: null,
                inputThreadCount: 4,
                expectedThreadCount: 4,
            ),
        ];

        yield 'thread count specified in schema and specified in input (CLI takes priority)' => [
            $defaultScenario->forValueForThreadCount(
                schemaThreads: 2,
                inputThreadCount: 4,
                expectedThreadCount: 4,
            ),
        ];

        yield 'minCoveredMsi not specified in schema and not specified in input' => [
            $defaultScenario->forValueForMinCoveredMsi(
                null,
                null,
                null,
            ),
        ];

        yield 'minCoveredMsi specified in schema and not specified in input' => [
            $defaultScenario->forValueForMinCoveredMsi(
                33.3,
                null,
                33.3,
            ),
        ];

        yield 'minCoveredMsi not specified in schema and specified in input' => [
            $defaultScenario->forValueForMinCoveredMsi(
                null,
                21.2,
                21.2,
            ),
        ];

        yield 'minCoveredMsi specified in schema and specified in input' => [
            $defaultScenario->forValueForMinCoveredMsi(
                33.3,
                21.2,
                21.2,
            ),
        ];

        yield 'timeoutsAsEscaped not specified in schema and false in input' => [
            $defaultScenario->forValueForTimeoutsAsEscaped(
                null,
                false,
                false,
            ),
        ];

        yield 'timeoutsAsEscaped not specified in schema and true in input' => [
            $defaultScenario->forValueForTimeoutsAsEscaped(
                null,
                true,
                true,
            ),
        ];

        yield 'timeoutsAsEscaped false in schema and false in input' => [
            $defaultScenario->forValueForTimeoutsAsEscaped(
                false,
                false,
                false,
            ),
        ];

        yield 'timeoutsAsEscaped true in schema and false in input' => [
            $defaultScenario->forValueForTimeoutsAsEscaped(
                true,
                false,
                true,
            ),
        ];

        yield 'timeoutsAsEscaped false in schema and true in input' => [
            $defaultScenario->forValueForTimeoutsAsEscaped(
                false,
                true,
                true,
            ),
        ];

        yield 'timeoutsAsEscaped true in schema and true in input' => [
            $defaultScenario->forValueForTimeoutsAsEscaped(
                true,
                true,
                true,
            ),
        ];

        yield 'maxTimeouts not specified in schema and not specified in input' => [
            $defaultScenario->forValueForMaxTimeouts(
                null,
                null,
                null,
            ),
        ];

        yield 'maxTimeouts specified in schema and not specified in input' => [
            $defaultScenario->forValueForMaxTimeouts(
                10,
                null,
                10,
            ),
        ];

        yield 'maxTimeouts not specified in schema and specified in input' => [
            $defaultScenario->forValueForMaxTimeouts(
                null,
                5,
                5,
            ),
        ];

        yield 'maxTimeouts specified in schema and specified in input' => [
            $defaultScenario->forValueForMaxTimeouts(
                10,
                5,
                5,
            ),
        ];

        yield 'no static analysis tool' => [
            $defaultScenario->forValueForStaticAnalysisTool(
                null,
                null,
                null,
            ),
        ];

        yield 'static analysis tool from config' => [
            $defaultScenario->forValueForStaticAnalysisTool(
                'phpstan',
                null,
                'phpstan',
            ),
        ];

        yield 'static analysis tool from input' => [
            $defaultScenario->forValueForStaticAnalysisTool(
                null,
                'phpstan',
                'phpstan',
            ),
        ];

        yield 'static analysis tool from config & input' => [
            $defaultScenario->forValueForStaticAnalysisTool(
                'phpstan',
                'phpstan',
                'phpstan',
            ),
        ];

        yield 'no test framework' => [
            $defaultScenario->forValueForTestFramework(
                null,
                null,
                'phpunit',
                '',
            ),
        ];

        yield 'test framework from config' => [
            $defaultScenario->forValueForTestFramework(
                'phpspec',
                null,
                'phpspec',
                '',
            ),
        ];

        yield 'test framework from input' => [
            $defaultScenario->forValueForTestFramework(
                null,
                'phpspec',
                'phpspec',
                '',
            ),
        ];

        yield 'test framework from config & input' => [
            $defaultScenario->forValueForTestFramework(
                'phpunit',
                'phpspec',
                'phpspec',
                '',
            ),
        ];

        yield 'test no test PHP options' => [
            $defaultScenario->forValueForInitialTestsPhpOptions(
                null,
                null,
                null,
            ),
        ];

        yield 'test test PHP options from config' => [
            $defaultScenario->forValueForInitialTestsPhpOptions(
                '-d zend_extension=xdebug.so',
                null,
                '-d zend_extension=xdebug.so',
            ),
        ];

        yield 'test test PHP options from input' => [
            $defaultScenario->forValueForInitialTestsPhpOptions(
                null,
                '-d zend_extension=xdebug.so',
                '-d zend_extension=xdebug.so',
            ),
        ];

        yield 'test test PHP options from config & input' => [
            $defaultScenario->forValueForInitialTestsPhpOptions(
                '-d zend_extension=another_xdebug.so',
                '-d zend_extension=xdebug.so',
                '-d zend_extension=xdebug.so',
            ),
        ];

        yield 'test no framework PHP options' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                'phpunit',
                null,
                null,
                '',
            ),
        ];

        yield 'test framework PHP options from config' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                'phpunit',
                '--debug',
                null,
                '--debug',
            ),
        ];

        yield 'test framework PHP options from config are normalized for PHPUnit' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                'phpunit',
                'debug --stop-on-failure',
                null,
                '--debug --stop-on-failure',
            ),
        ];

        yield 'test framework PHP options from input' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                'phpunit',
                null,
                '--debug',
                '--debug',
            ),
        ];

        yield 'test framework PHP options from input are normalized for PHPUnit' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                'phpunit',
                null,
                '--debug --stop-on-failure',
                '--debug --stop-on-failure',
            ),
        ];

        yield 'test framework PHP options from input are normalized for PHPUnit (missing leading dashes)' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                'phpunit',
                null,
                'debug stop-on-failure',
                '--debug stop-on-failure',
            ),
        ];

        yield 'test framework PHP options from input for PHPUnit with short option' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                'phpunit',
                null,
                '-v debug --stop-on-failure -c phpunit_autoreview',
                // Incorrect current behaviour: the splitter normalises all options to long options.
                '--v debug --stop-on-failure -c phpunit_autoreview',
            ),
        ];

        yield 'test framework PHP options from input for PHPUnit with spaces' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                'phpunit',
                null,
                '--filter "a test with spaces"',
                '--filter "a test with spaces"',
            ),
        ];

        yield 'test framework PHP options from config & input' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                'phpunit',
                '--stop-on-failure',
                '--debug',
                '--debug',
            ),
        ];

        yield 'test framework PHP options from config with another test framework' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                'phpspec',
                '--debug',
                null,
                '--debug',
            ),
        ];

        yield 'test framework PHP options from config are not normalized for another test framework' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                'phpspec',
                'debug --stop-on-failure',
                null,
                'debug --stop-on-failure',
            ),
        ];

        yield 'test framework PHP options from input are not normalized for another test framework' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                'phpspec',
                null,
                'debug --stop-on-failure',
                'debug --stop-on-failure',
            ),
        ];

        yield 'test framework PHP options from input are normalized for another test framework (missing leading dashes)' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                'phpspec',
                null,
                'debug stop-on-failure',
                'debug stop-on-failure',
            ),
        ];

        yield 'test framework PHP options from input for another test framework with short option' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                'phpspec',
                null,
                '-v debug --stop-on-failure -c phpunit_autoreview',
                '-v debug --stop-on-failure -c phpunit_autoreview',
            ),
        ];

        yield 'test framework PHP options from input for another test framework with spaces' => [
            $defaultScenario->forValueForTestFrameworkExtraOptions(
                'phpspec',
                null,
                '--filter "a test with spaces"',
                '--filter "a test with spaces"',
            ),
        ];

        yield 'test no static analysis tool options' => [
            $defaultScenario->forValueForStaticAnalysisToolOptions(
                null,
                null,
                null,
            ),
        ];

        yield 'test static analysis tool options from config' => [
            $defaultScenario->forValueForStaticAnalysisToolOptions(
                '--memory-limit=-1',
                null,
                '--memory-limit=-1',
            ),
        ];

        yield 'test static analysis tool options from input' => [
            $defaultScenario->forValueForStaticAnalysisToolOptions(
                null,
                '--memory-limit=-1',
                '--memory-limit=-1',
            ),
        ];

        yield 'test static analysis tool options from config & input' => [
            $defaultScenario->forValueForStaticAnalysisToolOptions(
                '--level=max',
                '--memory-limit=-1',
                '--memory-limit=-1',
            ),
        ];

        yield 'PHPUnit test framework' => [
            $defaultScenario->forValueForTestFrameworkKey(
                'phpunit',
                '--debug',
                '--debug',
            ),
        ];

        yield 'phpSpec test framework' => [
            $defaultScenario->forValueForTestFrameworkKey(
                'phpspec',
                '--debug',
                '--debug',
            ),
        ];

        yield 'codeception test framework' => [
            $defaultScenario->forValueForTestFrameworkKey(
                'codeception',
                '--debug',
                '--debug',
            ),
        ];

        yield 'no mutator' => [
            $defaultScenario->forValueForMutators(
                [],
                '',
                false,
                self::getDefaultMutators(),
            ),
        ];

        yield 'mutators from config' => [
            $defaultScenario->forValueForMutators(
                [
                    '@default' => false,
                    'MethodCallRemoval' => (object) [
                        'ignore' => [
                            'Infection\FileSystem\Finder\SourceFilesFinder::__construct::63',
                        ],
                    ],
                ],
                '',
                false,
                [
                    'MethodCallRemoval' => new IgnoreMutator(
                        new IgnoreConfig([
                            'Infection\FileSystem\Finder\SourceFilesFinder::__construct::63',
                        ]),
                        new MethodCallRemoval(),
                    ),
                ],
            ),
        ];

        yield 'noop mutators from config' => [
            $defaultScenario->forValueForMutators(
                [
                    '@default' => false,
                    'MethodCallRemoval' => (object) [
                        'ignore' => [
                            'Infection\FileSystem\Finder\SourceFilesFinder::__construct::63',
                        ],
                    ],
                ],
                '',
                true,
                [
                    'MethodCallRemoval' => new NoopMutator(new IgnoreMutator(
                        new IgnoreConfig([
                            'Infection\FileSystem\Finder\SourceFilesFinder::__construct::63',
                        ]),
                        new MethodCallRemoval(),
                    )),
                ],
            ),
        ];

        yield 'ignore source code by regex' => [
            $defaultScenario->forValueForIgnoreSourceCodeByRegex(
                [
                    '@default' => false,
                    'MethodCallRemoval' => (object) [
                        'ignoreSourceCodeByRegex' => ['Assert::.*'],
                    ],
                ],
                ['MethodCallRemoval' => ['Assert::.*']],
            ),
        ];

        yield 'ignore source code by regex with duplicates' => [
            $defaultScenario->forValueForIgnoreSourceCodeByRegex(
                [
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
                ['MethodCallRemoval' => ['Assert::.*', 'Test::.*']],
            ),
        ];

        yield 'mutators from config & input' => [
            $defaultScenario->forValueForMutators(
                [
                    '@default' => true,
                    'global-ignoreSourceCodeByRegex' => ['Assert::.*'],
                    'MethodCallRemoval' => (object) [
                        'ignore' => [
                            'Infection\FileSystem\Finder\SourceFilesFinder::__construct::63',
                        ],
                    ],
                ],
                'AssignmentEqual,EqualIdentical',
                false,
                [
                    'AssignmentEqual' => new AssignmentEqual(),
                    'EqualIdentical' => new EqualIdentical(),
                ],
                [
                    'AssignmentEqual' => ['Assert::.*'],
                    'EqualIdentical' => ['Assert::.*'],
                ],
            ),
        ];

        yield 'without any filters' => [
            $defaultScenario
                ->forSourceFilter(
                    sourceFilter: null,
                    expectedSourceFilter: null,
                ),
        ];

        yield 'without source files filters' => [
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

        yield 'with git filters' => [
            $defaultScenario
                ->forSourceFilter(
                    sourceFilter: new IncompleteGitDiffFilter('AD', null),
                    expectedSourceFilter: new GitDiffFilter('AD', 'reference(test/default)'),
                ),
        ];

        yield 'source directories resolve against the Infection configuration directory' => [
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

        yield 'positional classification uses resolved source directories' => [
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

        yield 'positional source paths become a PlainFilter (with deduplication)' => [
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

        yield 'positional test paths become testFrameworkExtraOptions' => [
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

        yield 'positional paths with both source and test paths' => [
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

        yield 'positional source selectors and function names preserve path filters and test paths' => [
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

        yield 'positional test paths with existing testFrameworkExtraArgs throws' => [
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

        yield 'with git filters and base branch' => [
            $defaultScenario
                ->forSourceFilter(
                    sourceFilter: new IncompleteGitDiffFilter('AD', 'upstream/main'),
                    expectedSourceFilter: new GitDiffFilter('AD', 'reference(upstream/main)'),
                ),
        ];

        yield 'with project directory input' => [
            $defaultScenario->forProjectDirectory(
                projectDirectoryInput: '/path/to/project',
                resolvedProjectDirectory: null,
                expected: '/path/to/project',
            ),
        ];

        yield 'with relative project directory input' => [
            $defaultScenario->forProjectDirectory(
                projectDirectoryInput: 'relative-path/to/project',
                resolvedProjectDirectory: null,
                expected: 'relative-path/to/project',
            ),
        ];

        yield 'without project directory input and with a resolved project directory' => [
            $defaultScenario->forProjectDirectory(
                projectDirectoryInput: null,
                resolvedProjectDirectory: self::DEFAULT_PROJECT_DIRECTORY,
                expected: self::DEFAULT_PROJECT_DIRECTORY,
            ),
        ];

        yield 'without project directory input nor resolved project directory' => [
            $defaultScenario->forProjectDirectory(
                projectDirectoryInput: null,
                resolvedProjectDirectory: null,
                expected: new InvalidArgumentException(
                    'Could not resolve the project directory.',
                ),
            ),
        ];

        yield 'with project directory input & resolved project directory' => [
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
