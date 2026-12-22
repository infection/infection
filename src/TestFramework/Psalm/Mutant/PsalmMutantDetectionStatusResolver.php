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

namespace Infection\TestFramework\Psalm\Mutant;

use function array_column;
use function array_reverse;
use function explode;
use function in_array;
use Infection\Mutant\DetectionStatus;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use Infection\TestFramework\Psalm\Throwable\OverlayAnalysisUnavailable;
use function is_array;
use function is_int;
use function is_string;
use Override;
use Safe\Exceptions\JsonException;
use function Safe\json_decode;
use function str_starts_with;

/**
 * "psalm --overlay" prints its answer as one line of JSON: the new issues, or an error when it
 * has no answer.
 *
 * The answer decides, not the exit code: a wrapper script can lose the exit code, and other
 * failures use the same ones. A mutant without an answer has escaped, because static analysis
 * only sees the mutants that the tests did not kill, and errors count as detected in the MSI.
 *
 * @see https://psalm.dev/docs/running_psalm/overlays/
 *
 * @internal
 */
final class PsalmMutantDetectionStatusResolver implements MutantProcessDetectionStatusResolver
{
    private const int PROTOCOL_VERSION = 0;

    private const string ERROR_SEVERITY = 'error';

    private const string TIMEOUT_FAILURE = 'timeout';

    /**
     * These failures do not depend on the mutant.
     */
    private const array SETUP_FAILURES = [
        'config',
        'invalid_request',
        'references_not_recorded',
        'references_stale',
        'project_changed',
    ];

    /**
     * @throws OverlayAnalysisUnavailable
     */
    #[Override]
    public function resolve(
        string $stdout,
        ?int $exitCode,
        bool $timedOut,
    ): DetectionStatus {
        if ($timedOut) {
            return DetectionStatus::TIMED_OUT;
        }

        $answer = self::findAnswer($stdout);

        if (is_array($answer['error'] ?? null)) {
            return self::resolveFailure($answer['error']);
        }

        if (self::hasNewError($answer)) {
            return DetectionStatus::KILLED_BY_STATIC_ANALYSIS;
        }

        return DetectionStatus::ESCAPED;
    }

    /**
     * PHP can print notices to the standard output before and after the answer.
     *
     * @throws OverlayAnalysisUnavailable
     *
     * @return array<array-key, mixed>
     */
    private static function findAnswer(string $stdout): array
    {
        foreach (array_reverse(explode("\n", $stdout)) as $line) {
            if (!str_starts_with($line, '{')) {
                continue;
            }

            $answer = self::decode($line);

            if (!is_int($answer['protocol'] ?? null)) {
                continue;
            }

            if ($answer['protocol'] !== self::PROTOCOL_VERSION) {
                throw OverlayAnalysisUnavailable::fromUnsupportedProtocol($answer['protocol'], self::PROTOCOL_VERSION);
            }

            return $answer;
        }

        return [];
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function decode(string $line): array
    {
        try {
            /** @var array<array-key, mixed> */
            return json_decode($line, true);
        } catch (JsonException) {
            return [];
        }
    }

    /**
     * @param array<array-key, mixed> $failure
     *
     * @throws OverlayAnalysisUnavailable
     */
    private static function resolveFailure(array $failure): DetectionStatus
    {
        $kind = self::getString($failure, 'kind', '');

        if (in_array($kind, self::SETUP_FAILURES, true)) {
            throw OverlayAnalysisUnavailable::fromFailure(
                $kind,
                self::getString($failure, 'message', 'no message'),
            );
        }

        if ($kind === self::TIMEOUT_FAILURE) {
            return DetectionStatus::TIMED_OUT;
        }

        return DetectionStatus::ESCAPED;
    }

    /**
     * @param array<array-key, mixed> $answer
     */
    private static function hasNewError(array $answer): bool
    {
        if (!is_array($answer['new_issues'] ?? null)) {
            return false;
        }

        /** @var array<array-key, array<string, mixed>> $newIssues */
        $newIssues = $answer['new_issues'];

        return in_array(self::ERROR_SEVERITY, array_column($newIssues, 'severity'), true);
    }

    /**
     * @param array<array-key, mixed> $failure
     */
    private static function getString(array $failure, string $key, string $default): string
    {
        return is_string($failure[$key] ?? null) ? $failure[$key] : $default;
    }
}
