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

namespace Infection\TestFramework\PhpUnit\Mutant;

use function array_filter;
use function in_array;
use Infection\Mutant\DetectionStatus;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use function is_array;
use JsonException;
use Override;
use function Safe\json_decode;
use function Safe\preg_match;
use UnexpectedValueException;

/**
 * @internal
 */
final readonly class PHPUnitMutantDetectionStatusResolver implements MutantProcessDetectionStatusResolver
{
    private const int PROCESS_MIN_ERROR_CODE = 100;

    public function __construct(
        private bool $useJson = false,
    ) {
    }

    /**
     * @throws UnexpectedValueException
     */
    #[Override]
    public function resolve(string $stdout, ?int $exitCode, bool $timedOut): DetectionStatus
    {
        if ($timedOut) {
            return DetectionStatus::TIMED_OUT;
        }

        if ($exitCode !== null && $exitCode > self::PROCESS_MIN_ERROR_CODE) {
            return DetectionStatus::ERROR;
        }

        if ($exitCode === 0 && $this->testsPass($stdout)) {
            return DetectionStatus::ESCAPED;
        }

        if ($this->isSyntaxError($stdout)) {
            return DetectionStatus::SYNTAX_ERROR;
        }

        return DetectionStatus::KILLED_BY_TESTS;
    }

    /**
     * @throws UnexpectedValueException
     */
    public function testsPass(string $output): bool
    {
        if ($this->useJson) {
            return self::jsonTestsPass($output);
        }

        if (preg_match('/failures!/i', $output) === 1) {
            return false;
        }

        if (preg_match('/errors!/i', $output) === 1) {
            return false;
        }

        // OK (XX tests, YY assertions)
        $isOk = preg_match('/OK\s\(/', $output) === 1;

        // "OK, but incomplete, skipped, or risky tests!"
        $isOkWithInfo = preg_match('/OK\s?,/', $output) === 1;

        // "Warnings!" - e.g. when deprecated functions are used, but tests pass
        $isWarning = preg_match('/warnings!/i', $output) === 1;

        // "No tests executed!" - e.g. when --filter option contains too large regular expression
        $isNoTestsExecuted = preg_match('/No tests executed!/i', $output) === 1;

        return $isOk || $isOkWithInfo || $isWarning || $isNoTestsExecuted;
    }

    /**
     * @throws UnexpectedValueException
     */
    public function isSyntaxError(string $output): bool
    {
        if ($this->useJson) {
            $report = self::decodeJsonReport($output);

            return array_filter(
                $report['observations'],
                static fn (mixed $observation): bool => ($observation['throwable']['class'] ?? null) === 'ParseError',
            ) !== [];
        }

        return preg_match('/ParseError: syntax error/i', $output) === 1;
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function jsonTestsPass(string $output): bool
    {
        $outcome = self::decodeJsonReport($output)['outcome'];

        return ($outcome['shellExitCode'] ?? null) === 0
            && in_array($outcome['status'] ?? null, ['completed', 'stopped'], true);
    }

    /**
     * @throws UnexpectedValueException
     *
     * @return array{outcome: array<array-key, mixed>, observations: array<array-key, mixed>, ...}
     */
    private static function decodeJsonReport(string $output): array
    {
        try {
            return self::validateJsonReport(json_decode($output, true));
        } catch (JsonException $exception) {
            throw new UnexpectedValueException(
                'Could not decode the PHPUnit JSON report. Check for additional output on stdout.',
                previous: $exception,
            );
        }
    }

    /**
     * @throws UnexpectedValueException
     *
     * @return array{outcome: array<array-key, mixed>, observations: array<array-key, mixed>, ...}
     */
    private static function validateJsonReport(mixed $report): array
    {
        if (!is_array($report)
            || ($report['schemaVersion'] ?? null) !== 1
            || !is_array($report['outcome'] ?? null)
            || !isset($report['outcome']['status'], $report['outcome']['shellExitCode'])
            || !is_array($report['observations'] ?? null)
        ) {
            throw new UnexpectedValueException('Expected a PHPUnit JSON report with schema version 1.');
        }

        return $report;
    }
}
