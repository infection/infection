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

namespace Infection\Mutator\IgnoreUsage;

use function array_keys;
use function array_values;
use function count;
use Infection\Console\ConsoleOutput;
use Infection\Mutator\MutatorFactory;
use Infection\Mutator\MutatorResolver;
use function sprintf;
use stdClass;
use Symfony\Component\Filesystem\Path;
use Webmozart\Assert\Assert;

/**
 * Reports the ignores that excluded no mutation during the run, and fails the run if configured
 * to do so.
 *
 * @internal
 * @final
 */
class UnmatchedIgnoresChecker
{
    public const string MODE_WARN = 'warn';

    public const string MODE_FAIL = 'fail';

    public const string MODE_OFF = 'off';

    public const array MODES = [
        self::MODE_WARN,
        self::MODE_FAIL,
        self::MODE_OFF,
    ];

    private const string GLOBAL_IGNORE_SETTING = 'global-ignore';

    private const string GLOBAL_IGNORE_SOURCE_CODE_BY_REGEX_SETTING = 'global-ignoreSourceCodeByRegex';

    /**
     * @param array<string, mixed> $schemaMutators The "mutators" entry of the configuration file, as written.
     * @param list<string> $enabledMutatorNames
     */
    public function __construct(
        private readonly IgnoreUsageTracker $ignoreUsageTracker,
        private readonly ConsoleOutput $consoleOutput,
        private readonly MutatorResolver $mutatorResolver,
        private readonly array $schemaMutators,
        private readonly array $enabledMutatorNames,
        private readonly string $configurationPathname,
        private readonly string $configurationDirectory,
        private readonly string $mode,
    ) {
    }

    /**
     * @throws UnmatchedIgnoresFound
     */
    public function check(): void
    {
        if (!$this->ignoreUsageTracker->enabled) {
            return;
        }

        $unmatchedIgnores = [
            ...$this->findUnmatchedPatterns(),
            ...$this->findUnmatchedAnnotations(),
        ];

        if ($unmatchedIgnores === []) {
            return;
        }

        $this->consoleOutput->logUnmatchedIgnores($unmatchedIgnores);

        if ($this->mode === self::MODE_FAIL) {
            throw UnmatchedIgnoresFound::create(count($unmatchedIgnores));
        }
    }

    /**
     * @return list<string>
     */
    private function findUnmatchedPatterns(): array
    {
        $configFile = Path::makeRelative($this->configurationPathname, $this->configurationDirectory);
        $unmatched = [];

        foreach ($this->schemaMutators as $key => $value) {
            foreach ($this->getPatternsBySettingPath($key, $value) as [$settingPath, $setting, $patterns]) {
                $mutatorNames = $this->getMutatorNamesInScope($key);

                foreach ($patterns as $pattern) {
                    if ($this->isPatternMatched($setting, $mutatorNames, $pattern)) {
                        continue;
                    }

                    $unmatched[] = sprintf(
                        '%s: %s: "%s" matched no mutations.',
                        $configFile,
                        $settingPath,
                        $pattern,
                    );
                }
            }
        }

        return $unmatched;
    }

    /**
     * @return list<array{string, IgnoreUsageTracker::IGNORE_SETTING|IgnoreUsageTracker::IGNORE_SOURCE_CODE_BY_REGEX_SETTING, list<string>}>
     */
    private function getPatternsBySettingPath(string $key, mixed $value): array
    {
        if ($key === self::GLOBAL_IGNORE_SETTING) {
            return [['mutators.' . $key, IgnoreUsageTracker::IGNORE_SETTING, self::toPatterns($value)]];
        }

        if ($key === self::GLOBAL_IGNORE_SOURCE_CODE_BY_REGEX_SETTING) {
            return [['mutators.' . $key, IgnoreUsageTracker::IGNORE_SOURCE_CODE_BY_REGEX_SETTING, self::toPatterns($value)]];
        }

        if (!$value instanceof stdClass) {
            return [];
        }

        $patternsBySettingPath = [];

        foreach ([IgnoreUsageTracker::IGNORE_SETTING, IgnoreUsageTracker::IGNORE_SOURCE_CODE_BY_REGEX_SETTING] as $setting) {
            if (!isset($value->{$setting})) {
                continue;
            }

            $patternsBySettingPath[] = [sprintf('mutators.%s.%s', $key, $setting), $setting, self::toPatterns($value->{$setting})];
        }

        return $patternsBySettingPath;
    }

    /**
     * The configuration file is validated against the schema before this runs, so the value is a
     * list of strings: this only makes it explicit.
     *
     * @return list<string>
     */
    private static function toPatterns(mixed $value): array
    {
        Assert::isArray($value);
        Assert::allString($value);

        return array_values($value);
    }

    /**
     * @return list<string>
     */
    private function getMutatorNamesInScope(string $key): array
    {
        if ($key === self::GLOBAL_IGNORE_SETTING || $key === self::GLOBAL_IGNORE_SOURCE_CODE_BY_REGEX_SETTING) {
            return $this->enabledMutatorNames;
        }

        $mutatorNames = [];

        foreach (array_keys($this->mutatorResolver->resolve([$key => true])) as $mutatorClassName) {
            $mutatorNames[] = MutatorFactory::getMutatorNameForClassName($mutatorClassName);
        }

        return $mutatorNames;
    }

    /**
     * @param IgnoreUsageTracker::IGNORE_SETTING|IgnoreUsageTracker::IGNORE_SOURCE_CODE_BY_REGEX_SETTING $setting
     * @param list<string> $mutatorNames
     */
    private function isPatternMatched(string $setting, array $mutatorNames, string $pattern): bool
    {
        foreach ($mutatorNames as $mutatorName) {
            if ($this->ignoreUsageTracker->hasMatchedPattern($setting, $mutatorName, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function findUnmatchedAnnotations(): array
    {
        $unmatched = [];

        foreach ($this->ignoreUsageTracker->getUnmatchedAnnotations() as [$filePath, $line, $annotation]) {
            $unmatched[] = sprintf(
                '%s:%d: %s matched no mutations.',
                Path::makeRelative($filePath, $this->configurationDirectory),
                $line,
                $annotation,
            );
        }

        return $unmatched;
    }
}
