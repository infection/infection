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

namespace Infection\Configuration;

use function array_fill_keys;
use function array_key_exists;
use function array_map;
use function array_unique;
use function array_values;
use function dirname;
use function explode;
use function implode;
use function in_array;
use Infection\Configuration\Entry\Logs;
use Infection\Configuration\Entry\Mago;
use Infection\Configuration\Entry\PhpStan;
use Infection\Configuration\Entry\PhpUnit;
use Infection\Configuration\ProjectDirectoryProvider\ProjectDirectoryProvider;
use Infection\Configuration\Schema\SchemaConfiguration;
use Infection\Configuration\SourceFilter\ChangedLinesByFileFilter;
use Infection\Configuration\SourceFilter\GitDiffFileFilter;
use Infection\Configuration\SourceFilter\GitDiffFilter;
use Infection\Configuration\SourceFilter\IncompleteGitDiffFilter;
use Infection\Configuration\SourceFilter\PlainFilter;
use Infection\Configuration\SourceFilter\PositionalArgumentsFilter;
use Infection\Configuration\SourceFilter\SourceFilter;
use Infection\Differ\ChangedLinesParser;
use Infection\Differ\Throwable\InvalidDiffFormat;
use Infection\FileSystem\FileSystem;
use Infection\FileSystem\Locator\FileOrDirectoryNotFound;
use Infection\FileSystem\TmpDirProvider;
use Infection\Framework\Console\Terminal;
use Infection\Git\Git;
use Infection\Mutator\ConfigurableMutator;
use Infection\Mutator\Mutator;
use Infection\Mutator\MutatorFactory;
use Infection\Mutator\MutatorParser;
use Infection\Mutator\MutatorResolver;
use Infection\Reporter\FileReporter;
use Infection\Resource\Processor\CpuCoresCountProvider;
use Infection\Source\Exception\NoSourceFound;
use Infection\TestFramework\TestFrameworkTypes;
use function ltrim;
use OndraM\CiDetector\CiDetector;
use OndraM\CiDetector\CiDetectorInterface;
use OndraM\CiDetector\Exception\CiNotDetectedException;
use PhpParser\Node;
use function sprintf;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Path;
use function sys_get_temp_dir;
use Webmozart\Assert\Assert;

/**
 * @internal
 */
final readonly class ConfigurationFactory
{
    /**
     * Default allowed timeout (on a test basis) in seconds
     */
    public const int DEFAULT_TIMEOUT = 10;

    private const int DEFAULT_DOTS_PER_ROW = 50;

    public function __construct(
        private TmpDirProvider $tmpDirProvider,
        private MutatorResolver $mutatorResolver,
        private MutatorFactory $mutatorFactory,
        private MutatorParser $mutatorParser,
        private CiDetectorInterface $ciDetector,
        private Git $git,
        private GitDiffRootResolver $gitDiffRootResolver,
        private ProjectDirectoryProvider $projectDirectoryProvider,
        private CpuCoresCountProvider $cpuCoresCountProvider,
        private PositionalArgumentsClassifier $positionalArgumentsClassifier,
        private FileSystem $fileSystem,
        private Terminal $terminal,
    ) {
    }

    /**
     * @param non-empty-string|null $projectDirectory Absolute path.
     * @param positive-int|'auto'|'max'|null $threadCount
     * @param positive-int|'max'|null $dotsPerRow
     * @param list<non-empty-string> $mutantIds
     *
     * @throws FileOrDirectoryNotFound
     * @throws InvalidDiffFormat
     * @throws NoSourceFound
     */
    public function create(
        SchemaConfiguration $schema,
        ?string $existingCoveragePath,
        ?string $initialTestsPhpOptions,
        bool $skipInitialTests,
        string $logVerbosity,
        bool $debug,
        bool $withUncovered,
        bool $noProgress,
        bool $forceProgress,
        ?bool $ignoreMsiWithNoMutations,
        ?float $minMsi,
        ?int $numberOfShownMutations,
        ?float $minCoveredMsi,
        bool $timeoutsAsEscaped,
        ?int $maxTimeouts,
        int $msiPrecision,
        string $mutatorsInput,
        ?string $testFramework,
        ?string $testFrameworkExtraOptions,
        ?string $testFrameworkExtraArgs,
        ?string $staticAnalysisToolOptions,
        PlainFilter|IncompleteGitDiffFilter|GitDiffFileFilter|PositionalArgumentsFilter|null $sourceFilter,
        int|string|null $threadCount,
        string|int|null $dotsPerRow,
        bool $dryRun,
        ?bool $useGitHubLogger,
        ?string $gitlabLogFilePath,
        ?string $htmlLogFilePath,
        ?string $textLogFilePath,
        ?string $summaryJsonLogFilePath,
        ?string $jsonLogFilePath,
        bool $useNoopMutators,
        bool $executeOnlyCoveringTestCases,
        ?string $mapSourceClassToTestStrategy,
        ?string $projectDirectory,
        ?string $staticAnalysisTool,
        array $mutantIds,
    ): Configuration {
        $configDir = dirname($schema->pathname);

        $namespacedTmpDir = $this->retrieveTmpDir($schema, $configDir);

        $testFramework ??= $schema->testFramework ?? TestFrameworkTypes::PHPUNIT;
        $resultStaticAnalysisTool = $staticAnalysisTool ?? $schema->staticAnalysisTool;

        $skipCoverage = $existingCoveragePath !== null;

        $coverageBasePath = self::retrieveCoverageBasePath(
            $existingCoveragePath,
            $configDir,
            $namespacedTmpDir,
        );

        $this->includeUserBootstrap($schema->bootstrap);

        $resolvedMutatorsArray = $this->resolveMutators($schema->mutators, $mutatorsInput);

        $mutators = $this->mutatorFactory->create($resolvedMutatorsArray, $useNoopMutators);
        $ignoreSourceCodeMutatorsMap = $this->retrieveIgnoreSourceCodeMutatorsMap($resolvedMutatorsArray);

        $source = ResolvedSource::create(
            $schema->source,
            $configDir,
        );

        [$sourceFilter, $testFrameworkExtraArgs, $classifiedPositionalArguments] = $this->refineFilterIfNecessary(
            $sourceFilter,
            $source,
            $testFrameworkExtraArgs,
        );

        return new Configuration(
            processTimeout: $schema->timeout ?? self::DEFAULT_TIMEOUT,
            source: $source,
            sourceFilter: $sourceFilter,
            classifiedPositionalArguments: $classifiedPositionalArguments,
            logs: $this->retrieveLogs($schema->logs, $configDir, $useGitHubLogger, $gitlabLogFilePath, $htmlLogFilePath, $textLogFilePath, $summaryJsonLogFilePath, $jsonLogFilePath),
            logVerbosity: $logVerbosity,
            tmpDir: $namespacedTmpDir,
            phpUnit: $this->retrievePhpUnit($schema, $configDir),
            phpStan: $this->retrievePhpStan($schema, $configDir),
            mago: $this->retrieveMago($schema, $configDir),
            mutators: $mutators,
            testFramework: $testFramework,
            bootstrap: $schema->bootstrap,
            initialTestsPhpOptions: $initialTestsPhpOptions ?? $schema->initialTestsPhpOptions,
            testFrameworkExtraOptions: self::retrieveTestFrameworkExtraArgs(
                $testFrameworkExtraOptions,
                $testFrameworkExtraArgs,
                $schema,
                $testFramework,
            ),
            staticAnalysisToolOptions: self::retrieveStaticAnalysisToolOptions($staticAnalysisToolOptions, $schema),
            coveragePath: $coverageBasePath,
            skipCoverage: $skipCoverage,
            skipInitialTests: $skipInitialTests,
            isDebugEnabled: $debug,
            withUncovered: $withUncovered,
            noProgress: $this->retrieveNoProgress($noProgress, $forceProgress),
            ignoreMsiWithNoMutations: self::retrieveIgnoreMsiWithNoMutations($ignoreMsiWithNoMutations, $schema),
            minMsi: self::retrieveMinMsi($minMsi, $schema),
            numberOfShownMutations: $numberOfShownMutations,
            minCoveredMsi: self::retrieveMinCoveredMsi($minCoveredMsi, $schema),
            timeoutsAsEscaped: self::retrieveTimeoutsAsEscaped($timeoutsAsEscaped, $schema),
            maxTimeouts: self::retrieveMaxTimeouts($maxTimeouts, $schema),
            msiPrecision: $msiPrecision,
            threadCount: $this->retrieveThreadCount($threadCount, $schema),
            dotsPerRow: $this->resolveDotsPerRow($dotsPerRow, $schema),
            isDryRun: $dryRun,
            ignoreSourceCodeMutatorsMap: $ignoreSourceCodeMutatorsMap,
            executeOnlyCoveringTestCases: $executeOnlyCoveringTestCases,
            mapSourceClassToTestStrategy: $mapSourceClassToTestStrategy,
            projectDirectory: $this->retrieveProjectDirectory($projectDirectory),
            staticAnalysisTool: $resultStaticAnalysisTool,
            mutantIds: $mutantIds,
            configurationPathname: $schema->pathname,
            debugTestFrameworkLogFile: self::retrieveDebugTestFrameworkLogFile(
                $schema->debugTestFrameworkLogFile,
                $configDir,
                $namespacedTmpDir,
            ),
        );
    }

    /**
     * @throws FileOrDirectoryNotFound
     */
    private function includeUserBootstrap(?string $bootstrap): void
    {
        if ($bootstrap === null) {
            return;
        }

        if (!$this->fileSystem->exists($bootstrap)) {
            throw FileOrDirectoryNotFound::fromFileName($bootstrap, [__DIR__]);
        }

        (static function (string $infectionBootstrapFile): void {
            require_once $infectionBootstrapFile;
        })($bootstrap);
    }

    /**
     * @param array<string, mixed> $schemaMutators
     *
     * @return array<class-string<Mutator<Node>&ConfigurableMutator<Node>>, mixed[]>
     */
    private function resolveMutators(array $schemaMutators, string $mutatorsInput): array
    {
        if ($schemaMutators === []) {
            $schemaMutators = ['@default' => true];
        }

        $parsedMutatorsInput = $this->mutatorParser->parse($mutatorsInput);

        if ($parsedMutatorsInput === []) {
            $mutatorsList = $schemaMutators;
        } else {
            $mutatorsList = array_fill_keys($parsedMutatorsInput, true);

            if (array_key_exists('global-ignoreSourceCodeByRegex', $schemaMutators)) {
                $mutatorsList['global-ignoreSourceCodeByRegex'] = $schemaMutators['global-ignoreSourceCodeByRegex'];
            }
        }

        return $this->mutatorResolver->resolve($mutatorsList);
    }

    private function retrieveTmpDir(
        SchemaConfiguration $schema,
        string $configDir,
    ): string {
        $tmpDir = (string) $schema->tmpDir;

        if ($tmpDir === '') {
            $tmpDir = sys_get_temp_dir();
        } elseif (!Path::isAbsolute($tmpDir)) {
            $tmpDir = sprintf('%s/%s', $configDir, $tmpDir);
        }

        return $this->tmpDirProvider->providePath($tmpDir);
    }

    private function retrievePhpUnit(SchemaConfiguration $schema, string $configDir): PhpUnit
    {
        return $schema->phpUnit->withAbsolutePaths($configDir);
    }

    private static function retrieveDebugTestFrameworkLogFile(
        ?string $logFile,
        string $configDir,
        string $tmpDir,
    ): string {
        if ($logFile === null) {
            return $tmpDir . '.debug.jsonl';
        }

        return Path::isAbsolute($logFile)
            ? $logFile
            : Path::join($configDir, $logFile);
    }

    private function retrievePhpStan(SchemaConfiguration $schema, string $configDir): PhpStan
    {
        return $schema->phpStan->withAbsolutePaths($configDir);
    }

    private function retrieveMago(SchemaConfiguration $schema, string $configDir): Mago
    {
        return $schema->mago->withAbsolutePaths($configDir);
    }

    private static function retrieveCoverageBasePath(
        ?string $existingCoveragePath,
        string $configDir,
        string $tmpDir,
    ): string {
        if ($existingCoveragePath === null) {
            return $tmpDir;
        }

        if (Path::isAbsolute($existingCoveragePath)) {
            return $existingCoveragePath;
        }

        return sprintf('%s/%s', $configDir, $existingCoveragePath);
    }

    private static function retrieveTestFrameworkExtraArgs(
        ?string $testFrameworkExtraOptions,
        ?string $testFrameworkExtraArgs,
        SchemaConfiguration $schema,
        string $testFramework,
    ): string {
        $extraArgs = $testFrameworkExtraArgs ?? $schema->testFrameworkExtraArgs ?? '';

        if ($extraArgs !== '') {
            return $extraArgs;
        }

        $extraOptions = $testFrameworkExtraOptions ?? $schema->testFrameworkExtraOptions ?? '';

        return $extraOptions === '' || $testFramework !== TestFrameworkTypes::PHPUNIT
            ? $extraOptions
            : self::retrieveLegacyPhpUnitTestFrameworkExtraOptions($extraOptions);
    }

    private static function retrieveLegacyPhpUnitTestFrameworkExtraOptions(string $extraOptions): string
    {
        return implode(
            ' ',
            array_map(
                static fn (string $option): string => '--' . $option,
                explode(' --', ltrim($extraOptions, '-')),
            ),
        );
    }

    private static function retrieveStaticAnalysisToolOptions(
        ?string $staticAnalysisToolOptions,
        SchemaConfiguration $schema,
    ): ?string {
        return $staticAnalysisToolOptions ?? $schema->staticAnalysisToolOptions;
    }

    private function retrieveNoProgress(bool $noProgress, bool $forceProgress): bool
    {
        return $noProgress || (!$forceProgress && $this->ciDetector->isCiDetected());
    }

    private static function retrieveIgnoreMsiWithNoMutations(
        ?bool $ignoreMsiWithNoMutations,
        SchemaConfiguration $schema,
    ): bool {
        return $ignoreMsiWithNoMutations ?? $schema->ignoreMsiWithNoMutations ?? false;
    }

    private static function retrieveMinMsi(?float $minMsi, SchemaConfiguration $schema): ?float
    {
        return $minMsi ?? $schema->minMsi;
    }

    private static function retrieveMinCoveredMsi(?float $minCoveredMsi, SchemaConfiguration $schema): ?float
    {
        return $minCoveredMsi ?? $schema->minCoveredMsi;
    }

    private static function retrieveTimeoutsAsEscaped(bool $timeoutsAsEscaped, SchemaConfiguration $schema): bool
    {
        return $timeoutsAsEscaped || ($schema->timeoutsAsEscaped ?? false);
    }

    private static function retrieveMaxTimeouts(?int $maxTimeouts, SchemaConfiguration $schema): ?int
    {
        return $maxTimeouts ?? $schema->maxTimeouts;
    }

    /**
     * @param array<class-string, mixed[]> $resolvedMutatorsMap
     *
     * @return array<string, array<int, string>>
     */
    private function retrieveIgnoreSourceCodeMutatorsMap(array $resolvedMutatorsMap): array
    {
        $map = [];

        foreach ($resolvedMutatorsMap as $mutatorClassName => $config) {
            if (array_key_exists('ignoreSourceCodeByRegex', $config)) {
                $mutatorName = MutatorFactory::getMutatorNameForClassName($mutatorClassName);

                Assert::isArray($config['ignoreSourceCodeByRegex']);

                $map[$mutatorName] = array_values(array_unique($config['ignoreSourceCodeByRegex']));
            }
        }

        return $map;
    }

    /**
     * @return array{0: PlainFilter|null, 1: string|null, 2: ClassifiedPositionalArguments}
     */
    private function resolvePositionalArgumentsFilter(
        PositionalArgumentsFilter $sourceFilter,
        ResolvedSource $source,
        ?string $testFrameworkExtraArgs,
    ): array {
        $classified = $this->positionalArgumentsClassifier->classify(
            $sourceFilter->arguments,
            $source,
        );

        $resolvedFilter = PlainFilter::tryToCreate($classified->sourcePaths);

        if ($classified->testPaths !== []) {
            Assert::null(
                $testFrameworkExtraArgs,
                'Cannot pass test paths as positional arguments together with the "--test-framework-extra-args" option. Use either form, not both.',
            );

            $testFrameworkExtraArgs = implode(' ', $classified->testPaths);
        }

        return [
            $resolvedFilter,
            $testFrameworkExtraArgs,
            $classified,
        ];
    }

    /**
     * @throws IOException
     * @throws InvalidDiffFormat
     * @throws NoSourceFound
     *
     * @return array{0: SourceFilter, 1: string|null, 2: ClassifiedPositionalArguments}
     */
    private function refineFilterIfNecessary(
        PlainFilter|IncompleteGitDiffFilter|GitDiffFileFilter|PositionalArgumentsFilter|null $sourceFilter,
        ResolvedSource $source,
        ?string $testFrameworkExtraArgs,
    ): array {
        $classified = new ClassifiedPositionalArguments([], [], []);

        if ($sourceFilter instanceof PositionalArgumentsFilter) {
            [$sourceFilter, $testFrameworkExtraArgs, $classified] = $this->resolvePositionalArgumentsFilter(
                $sourceFilter,
                $source,
                $testFrameworkExtraArgs,
            );
        }

        if ($sourceFilter instanceof IncompleteGitDiffFilter) {
            $sourceFilter = new GitDiffFilter(
                $sourceFilter->value,
                self::refineGitBase($sourceFilter->base),
            );
        }

        if ($sourceFilter instanceof GitDiffFileFilter) {
            $sourceFilter = $this->resolveGitDiffFileFilter($sourceFilter, $source->basePath);
        }

        return [
            new SourceFilter($sourceFilter, $classified->sourceSelectors),
            $testFrameworkExtraArgs,
            $classified,
        ];
    }

    /**
     * @throws IOException
     * @throws InvalidDiffFormat
     * @throws NoSourceFound
     */
    private function resolveGitDiffFileFilter(GitDiffFileFilter $gitDiffFileFilter, string $configDir): ChangedLinesByFileFilter
    {
        $pathname = Path::makeAbsolute($gitDiffFileFilter->pathname, $configDir);
        $diff = $this->fileSystem->readFile($pathname);

        $root = $this->gitDiffRootResolver->resolve($gitDiffFileFilter->root);
        $changedLinesRangesByFilePath = ChangedLinesParser::parseDiffFile($diff, $root);

        if ($changedLinesRangesByFilePath === []) {
            throw NoSourceFound::noChangedLinesForGitDiffFile($gitDiffFileFilter->pathname);
        }

        return new ChangedLinesByFileFilter($changedLinesRangesByFilePath);
    }

    private function retrieveLogs(Logs $logs, string $configDir, ?bool $useGitHubLogger, ?string $gitlabLogFilePath, ?string $htmlLogFilePath, ?string $textLogFilePath, ?string $summaryJsonLogFilePath, ?string $jsonLogFilePath): Logs
    {
        if ($useGitHubLogger !== null) {
            $logs->setUseGitHubAnnotationsLogger($useGitHubLogger);
        } elseif ($this->detectCiGithubActions()) {
            $logs->setUseGitHubAnnotationsLogger(true);
        }

        if ($gitlabLogFilePath !== null) {
            $logs->setGitlabLogFilePath($gitlabLogFilePath);
        }

        if ($htmlLogFilePath !== null) {
            $logs->setHtmlLogFilePath($htmlLogFilePath);
        }

        if ($textLogFilePath !== null) {
            $logs->setTextLogFilePath($textLogFilePath);
        }

        if ($summaryJsonLogFilePath !== null) {
            $logs->setSummaryJsonLogFilePath($summaryJsonLogFilePath);
        }

        if ($jsonLogFilePath !== null) {
            $logs->setJsonLogFilePath($jsonLogFilePath);
        }

        return new Logs(
            self::pathToAbsolute($logs->getTextLogFilePath(), $configDir),
            self::pathToAbsolute($logs->getHtmlLogFilePath(), $configDir),
            self::pathToAbsolute($logs->getSummaryLogFilePath(), $configDir),
            self::pathToAbsolute($logs->getJsonLogFilePath(), $configDir),
            self::pathToAbsolute($logs->getGitlabLogFilePath(), $configDir),
            self::pathToAbsolute($logs->getDebugLogFilePath(), $configDir),
            self::pathToAbsolute($logs->getPerMutatorFilePath(), $configDir),
            $logs->getUseGitHubAnnotationsLogger(),
            $logs->getStrykerConfig(),
            self::pathToAbsolute($logs->getSummaryJsonLogFilePath(), $configDir),
            self::pathToAbsolute(
                $logs->debugEventsLogFilePath,
                $configDir,
            ),
        );
    }

    private function detectCiGithubActions(): bool
    {
        try {
            $ci = $this->ciDetector->detect();
        } catch (CiNotDetectedException) {
            return false;
        }

        return $ci->getCiName() === CiDetector::CI_GITHUB_ACTIONS;
    }

    private static function pathToAbsolute(
        ?string $path,
        string $configDir,
    ): ?string {
        if ($path === null) {
            return null;
        }

        if (in_array($path, FileReporter::ALLOWED_PHP_STREAMS, true)) {
            return $path;
        }

        if (Path::isAbsolute($path)) {
            return $path;
        }

        return sprintf('%s/%s', $configDir, $path);
    }

    /**
     * @param positive-int|'auto'|'max'|null $threadCount
     *
     * @return positive-int
     */
    private function retrieveThreadCount(int|string|null $threadCount, SchemaConfiguration $schema): int
    {
        $threadCount ??= $schema->threads;

        return match ($threadCount) {
            null, 'auto' => $this->cpuCoresCountProvider->provideAuto(),
            'max' => $this->cpuCoresCountProvider->provideMax(),
            default => $threadCount,
        };
    }

    /**
     * @param positive-int|'max'|null $dotsPerRow
     *
     * @return positive-int
     */
    private function resolveDotsPerRow(string|int|null $dotsPerRow, SchemaConfiguration $schema): int
    {
        $dotsPerRow ??= $schema->dotsPerRow ?? self::DEFAULT_DOTS_PER_ROW;

        return $dotsPerRow === 'max'
            ? $this->terminal->getWidth()
            : $dotsPerRow;
    }

    /**
     * @param non-empty-string|null $base
     *
     * @return non-empty-string
     */
    private function refineGitBase(?string $base): string
    {
        // When the user gives a base, we need to try to refine it.
        // For example, if the user created their feature branch:
        //
        //  main:     A --- B --- C
        //                         \
        //  feature:                D --- E  (user changes)
        //
        // Later, after others push to main
        //
        //  main:     A --- B --- C --- F --- G --- H
        //                         \
        //  feature:                D --- E  (user changes)
        //
        // Then `git diff main HEAD` will give (D,E,F,G,H). So infection would
        // touch code the user did not touch.
        //
        // To prevent this, we try to find the best common ancestor, here C.
        // As a result, we would do `git diff C HEAD` which would give (D,E).
        return $this->git->getBaseReference($base ?? $this->git->getDefaultBase());
    }

    /**
     * @param non-empty-string|null $projectDirectory Absolute path.
     *
     * @return non-empty-string Absolute path.
     */
    private function retrieveProjectDirectory(?string $projectDirectory): string
    {
        $resolvedProjectDirectory = $projectDirectory ?? $this->projectDirectoryProvider->provide();

        Assert::notNull(
            $resolvedProjectDirectory,
            'Could not resolve the project directory.',
        );

        return $resolvedProjectDirectory;
    }
}
