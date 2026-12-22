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

use Infection\Mutant\DetectionStatus;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use function is_array;
use function is_int;
use Override;
use Safe\Exceptions\JsonException;
use function Safe\json_decode;

/**
 * "psalm --overlay" exits with 0 when the mutant adds no error, 2 when it adds at least one,
 * and 255 when it gives no answer (config error, missing or stale reference index, timeout,
 * crash).
 *
 * @see https://psalm.dev/docs/running_psalm/overlays/
 *
 * @internal
 */
final class PsalmMutantDetectionStatusResolver implements MutantProcessDetectionStatusResolver
{
    private const int EXIT_CODE_NO_NEW_ERROR = 0;

    private const int EXIT_CODE_NEW_ERRORS = 2;

    private const string TIMEOUT_ERROR = 'timeout';

    #[Override]
    public function resolve(
        string $stdout,
        ?int $exitCode,
        bool $timedOut,
    ): DetectionStatus {
        if ($timedOut) {
            return DetectionStatus::TIMED_OUT;
        }

        if ($exitCode === self::EXIT_CODE_NO_NEW_ERROR) {
            return DetectionStatus::ESCAPED;
        }

        $answer = self::decode($stdout);

        // Other failures can exit with 2 too, such as a normal run with errors or a broken
        // wrapper script: only an overlay answer is evidence against the mutant.
        if ($exitCode === self::EXIT_CODE_NEW_ERRORS && self::isOverlayAnswer($answer)) {
            return DetectionStatus::KILLED_BY_STATIC_ANALYSIS;
        }

        if (self::isTimeout($answer)) {
            return DetectionStatus::TIMED_OUT;
        }

        return DetectionStatus::ERROR;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function decode(string $stdout): array
    {
        try {
            /** @var array<array-key, mixed>|scalar|null $answer */
            $answer = json_decode($stdout, true);
        } catch (JsonException) {
            return [];
        }

        return is_array($answer) ? $answer : [];
    }

    /**
     * @param array<array-key, mixed> $answer
     */
    private static function isOverlayAnswer(array $answer): bool
    {
        return is_int($answer['protocol'] ?? null)
            && is_array($answer['new_issues'] ?? null);
    }

    /**
     * @param array<array-key, mixed> $answer
     */
    private static function isTimeout(array $answer): bool
    {
        return is_array($answer['error'] ?? null)
            && ($answer['error']['kind'] ?? null) === self::TIMEOUT_ERROR;
    }
}
