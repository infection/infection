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

namespace Infection\Configuration\Schema;

use function array_filter;
use function array_map;
use function array_values;
use Infection\Configuration\Entry\Logs;
use Infection\Configuration\Entry\Mago;
use Infection\Configuration\Entry\PhpStan;
use Infection\Configuration\Entry\PhpUnit;
use Infection\Configuration\Entry\Source;
use Infection\Configuration\Entry\StrykerConfig;
use Infection\Configuration\Entry\SvgBadgeConfig;
use Infection\Metrics\Percentage\PercentageThresholds;
use Infection\Report\SVG\SvgBadgeMetric;
use Infection\StaticAnalysis\StaticAnalysisToolTypes;
use Infection\TestFramework\TestFrameworkTypes;
use function property_exists;
use stdClass;
use function str_starts_with;
use function strtolower;
use function trim;
use Webmozart\Assert\Assert;

/**
 * @final
 */
class SchemaConfigurationFactory
{
    /**
     * @param non-empty-string $pathname
     */
    public function create(string $pathname, stdClass $rawConfig): SchemaConfiguration
    {
        /** @var stdClass $mago */
        $mago = $rawConfig->mago ?? new stdClass();

        // The threads value has already been validated against resources/schema.json.
        /** @var positive-int|'auto'|'max'|null $threads */
        $threads = $rawConfig->threads ?? null;

        self::assertTestFrameworkOptionsAreNotBothConfigured($rawConfig);

        return new SchemaConfiguration(
            pathname: $pathname,
            timeout: self::getTimeout($rawConfig),
            source: self::createSource($rawConfig->source),
            logs: self::createLogs($rawConfig->logs ?? new stdClass()),
            tmpDir: self::normalizeString($rawConfig->tmpDir ?? null),
            phpUnit: self::createPhpUnit($rawConfig->phpUnit ?? new stdClass()),
            phpStan: self::createPhpStan($rawConfig->phpStan ?? new stdClass()),
            mago: self::createMago($mago),
            ignoreMsiWithNoMutations: $rawConfig->ignoreMsiWithNoMutations ?? null,
            minMsi: $rawConfig->minMsi ?? null,
            minCoveredMsi: $rawConfig->minCoveredMsi ?? null,
            timeoutsAsEscaped: $rawConfig->timeoutsAsEscaped ?? null,
            maxTimeouts: $rawConfig->maxTimeouts ?? null,
            mutators: (array) ($rawConfig->mutators ?? []),
            testFramework: self::getTestFramework($rawConfig),
            bootstrap: self::normalizeString($rawConfig->bootstrap ?? null),
            initialTestsPhpOptions: self::normalizeString($rawConfig->initialTestsPhpOptions ?? null),
            testFrameworkExtraOptions: self::normalizeString($rawConfig->testFrameworkOptions ?? null),
            testFrameworkExtraArgs: self::normalizeString($rawConfig->testFrameworkExtraArgs ?? null),
            staticAnalysisToolOptions: self::normalizeString($rawConfig->staticAnalysisToolOptions ?? null),
            threads: $threads,
            dotsPerRow: $rawConfig->dotsPerRow ?? null,
            staticAnalysisTool: self::getStaticAnalysisTool($rawConfig),
            debugTestFrameworkLogFile: self::normalizeString($rawConfig->debug->logFile ?? null),
        );
    }

    private static function getTimeout(stdClass $rawConfig): ?float
    {
        $timeout = $rawConfig->timeout ?? null;

        Assert::nullOrGreaterThanEq($timeout, 0);

        return $timeout;
    }

    private static function assertTestFrameworkOptionsAreNotBothConfigured(stdClass $rawConfig): void
    {
        Assert::false(
            property_exists($rawConfig, 'testFrameworkOptions')
            && property_exists($rawConfig, 'testFrameworkExtraArgs'),
            'Cannot configure both the deprecated "testFrameworkOptions" and "testFrameworkExtraArgs".',
        );
    }

    /**
     * @return TestFrameworkTypes::*|null
     */
    private static function getTestFramework(stdClass $rawConfig): ?string
    {
        $testFramework = $rawConfig->testFramework ?? null;

        // This value is already vetted by the validation of the JSON against
        // the schema.json, hence there is no need to go an extra length about
        // the type.
        // It is more due to very defensive programming habits than necessity.
        Assert::nullOrOneOf($testFramework, TestFrameworkTypes::getTypes());

        // @phpstan-ignore return.type
        return $testFramework;
    }

    /**
     * @return StaticAnalysisToolTypes::*|null
     */
    private static function getStaticAnalysisTool(stdClass $rawConfig): ?string
    {
        $staticAnalysisTool = $rawConfig->staticAnalysisTool ?? null;

        // This value is already vetted by the validation of the JSON against
        // the schema.json, hence there is no need to go an extra length about
        // the type.
        // It is more due to very defensive programming habits than necessity.
        Assert::nullOrOneOf($staticAnalysisTool, StaticAnalysisToolTypes::getTypes());

        // @phpstan-ignore return.type
        return $staticAnalysisTool;
    }

    private static function createSource(stdClass $source): Source
    {
        return new Source(
            self::normalizeStringArray($source->directories ?? []),
            self::normalizeStringArray($source->excludes ?? []),
        );
    }

    private static function createLogs(stdClass $logs): Logs
    {
        /** @var string|null $debugEvents */
        $debugEvents = $logs->debugEvents ?? null;
        /** @var string|stdClass|null $svgBadge */
        $svgBadge = $logs->svgBadge ?? null;

        return new Logs(
            self::normalizeString($logs->text ?? null),
            self::normalizeString($logs->html ?? null),
            self::normalizeString($logs->summary ?? null),
            self::normalizeString($logs->json ?? null),
            self::normalizeString($logs->gitlab ?? null),
            self::normalizeString($logs->debug ?? null),
            self::normalizeString($logs->perMutator ?? null),
            $logs->github ?? false,
            self::createStrykerConfig($logs->stryker ?? null),
            self::normalizeString($logs->summaryJson ?? null),
            self::normalizeString($debugEvents),
            self::createSvgBadgeConfig($svgBadge),
        );
    }

    private static function createSvgBadgeConfig(string|stdClass|null $svgBadge): ?SvgBadgeConfig
    {
        /** @var string|null $path */
        $path = $svgBadge instanceof stdClass
            ? $svgBadge->path
            : $svgBadge;
        $path = self::normalizeString($path);

        if ($path === null) {
            Assert::false(
                $svgBadge instanceof stdClass,
                'The "logs.svgBadge.path" option requires a file path.',
            );

            return null;
        }

        Assert::false(
            self::isPhpStream($path),
            'The "logs.svgBadge" option requires a file path.',
        );

        $options = $svgBadge instanceof stdClass ? $svgBadge : null;
        /** @var object{medium?: float|int, high?: float|int}|null $thresholds */
        $thresholds = $options->thresholds ?? null;
        /** @var string $metric */
        $metric = $options->metric ?? SvgBadgeMetric::MSI->value;
        /** @var string|null $label */
        $label = $options->label ?? null;

        return new SvgBadgeConfig(
            $path,
            PercentageThresholds::create(
                medium: $thresholds->medium ?? null,
                high: $thresholds->high ?? null,
            ),
            SvgBadgeMetric::from($metric),
            $label,
        );
    }

    private static function isPhpStream(string $path): bool
    {
        return str_starts_with(strtolower($path), 'php://');
    }

    private static function createStrykerConfig(?stdClass $stryker): ?StrykerConfig
    {
        if ($stryker === null) {
            return null;
        }

        $branch = self::normalizeString($stryker->badge ?? $stryker->report ?? null);

        if ($branch === null) {
            return null;
        }

        if (($stryker->badge ?? null) !== null) {
            return StrykerConfig::forBadge($branch);
        }

        return StrykerConfig::forFullReport($branch);
    }

    private static function createPhpUnit(stdClass $phpUnit): PhpUnit
    {
        return new PhpUnit(
            self::normalizeString($phpUnit->configDir ?? null),
            self::normalizeString($phpUnit->customPath ?? null),
        );
    }

    private static function createPhpStan(stdClass $phpStan): PhpStan
    {
        return new PhpStan(
            self::normalizeString($phpStan->configDir ?? null),
            self::normalizeString($phpStan->customPath ?? null),
        );
    }

    private static function createMago(stdClass $mago): Mago
    {
        /**
         * Based on the schema validation this is guaranteed to be a string if it exists
         * @var string|null $customPath
         */
        $customPath = $mago->customPath ?? null;
        /**
         * Based on the schema validation this is guaranteed to be a string if it exists
         * @var string|null $configDir
         */
        $configDir = $mago->configDir ?? null;

        return new Mago(
            self::normalizeString($configDir),
            self::normalizeString($customPath),
        );
    }

    /**
     * @param string[] $values
     *
     * @return list<non-empty-string>
     */
    private static function normalizeStringArray(array $values): array
    {
        $normalizedValue = array_filter(array_map(trim(...), $values));

        return array_values($normalizedValue);
    }

    private static function normalizeString(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalizedValue = trim($value);

        return $normalizedValue === '' ? null : $normalizedValue;
    }
}
