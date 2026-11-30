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

use function array_key_exists;
use function sprintf;

/**
 * Records which ignores excluded at least one mutation during a run.
 *
 * Configured patterns are recorded per mutator, because the configuration only says which
 * mutators a pattern applies to after profiles and global settings are resolved. Annotations
 * are recorded by their source location: they are declared when mutation generation reaches an
 * annotated node, and marked as used when they prevent a mutation.
 *
 * An ignore counts as used when it would exclude a mutation, even if another ignore excludes
 * the same mutation too, so an ignore is never reported while it still excludes something.
 * This is one of the open decisions of https://github.com/infection/infection/issues/3752.
 *
 * @internal
 */
final class IgnoreUsageTracker
{
    public const string IGNORE_SETTING = 'ignore';

    public const string IGNORE_SOURCE_CODE_BY_REGEX_SETTING = 'ignoreSourceCodeByRegex';

    /**
     * Only the presence of a key matters, so the value is a constant: mutating it changes nothing.
     */
    private const bool MATCHED = true;

    /** @var array<string, array<string, array<string, true>>> */
    private array $matchedPatterns = [];

    /** @var array<string, array{string, int, string}> */
    private array $declaredAnnotations = [];

    /** @var array<string, true> */
    private array $matchedAnnotations = [];

    public function __construct(
        public readonly bool $enabled,
    ) {
    }

    /**
     * @param self::IGNORE_SETTING|self::IGNORE_SOURCE_CODE_BY_REGEX_SETTING $setting
     */
    public function matchPattern(string $setting, string $mutatorName, string $pattern): void
    {
        $this->matchedPatterns[$setting][$mutatorName][$pattern] = self::MATCHED;
    }

    /**
     * @param self::IGNORE_SETTING|self::IGNORE_SOURCE_CODE_BY_REGEX_SETTING $setting
     */
    public function hasMatchedPattern(string $setting, string $mutatorName, string $pattern): bool
    {
        return isset($this->matchedPatterns[$setting][$mutatorName][$pattern]);
    }

    public function declareAnnotation(string $filePath, int $line, string $annotation): void
    {
        $this->declaredAnnotations[self::createAnnotationKey($filePath, $line, $annotation)] = [$filePath, $line, $annotation];
    }

    public function matchAnnotation(string $filePath, int $line, string $annotation): void
    {
        $this->matchedAnnotations[self::createAnnotationKey($filePath, $line, $annotation)] = self::MATCHED;
    }

    /**
     * @return list<array{string, int, string}> File path, line and annotation of each unmatched annotation.
     */
    public function getUnmatchedAnnotations(): array
    {
        $unmatched = [];

        foreach ($this->declaredAnnotations as $key => $annotation) {
            if (array_key_exists($key, $this->matchedAnnotations)) {
                continue;
            }

            $unmatched[] = $annotation;
        }

        return $unmatched;
    }

    private static function createAnnotationKey(string $filePath, int $line, string $annotation): string
    {
        return sprintf('%s:%d:%s', $filePath, $line, $annotation);
    }
}
