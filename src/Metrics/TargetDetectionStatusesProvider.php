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

namespace Infection\Metrics;

use Generator;
use Infection\Configuration\Entry\Logs;
use Infection\Configuration\Entry\StrykerConfig;
use Infection\Console\LogVerbosity;
use Infection\Mutant\DetectionStatus;
use Infection\Reporter\TextFileReporter;
use function iterator_to_array;

/**
 * @internal
 * @final
 */
class TargetDetectionStatusesProvider
{
    public function __construct(
        private readonly Logs $logConfig,
        private readonly string $logVerbosity,
        private readonly bool $onlyCoveredMode,
        private readonly ?int $numberOfShownMutations,
        private readonly bool $withTimeouts = false,
    ) {
    }

    /**
     * Implementation follows the logic in LoggerFactory, TextFileLogger, etc.
     *
     * @see TextFileReporter
     *
     * @return array<key-of<DetectionStatus>, DetectionStatus>
     */
    public function get(): array
    {
        return iterator_to_array($this->findRequired());
    }

    /**
     * TODO This has to be a responsibility of loggers.
     *
     * @see https://github.com/infection/infection/pull/1430#pullrequestreview-535715334
     * @deprecated
     *
     * @return Generator<string, DetectionStatus>
     */
    private function findRequired(): Generator
    {
        if ($this->numberOfShownMutations !== 0) {
            yield DetectionStatus::ESCAPED->name => DetectionStatus::ESCAPED;

            if ($this->withTimeouts) {
                yield DetectionStatus::TIMED_OUT->name => DetectionStatus::TIMED_OUT;
            }
        }

        if (!$this->onlyCoveredMode) {
            yield DetectionStatus::NOT_COVERED->name => DetectionStatus::NOT_COVERED;
        }

        $strykerConfig = $this->logConfig->getStrykerConfig();
        $isStrykerFullReportEnabled = $strykerConfig instanceof StrykerConfig && $strykerConfig->isForFullReport();

        // Stryker HTML report needs all mutation results.
        if ($isStrykerFullReportEnabled) {
            yield from DetectionStatus::getIndexedCases();

            return;
        }

        // This one stops all file logging.
        if ($this->logVerbosity === LogVerbosity::NONE) {
            return;
        }

        // This one requires them all.
        if ($this->logConfig->getDebugLogFilePath() !== null) {
            yield from DetectionStatus::getIndexedCases();

            return;
        }

        // Per mutator logger needs all mutation results to make a summary.
        if ($this->logConfig->getPerMutatorFilePath() !== null) {
            yield from DetectionStatus::getIndexedCases();

            return;
        }

        // HTML logger needs all mutation results to make a summary.
        if ($this->logConfig->getHtmlLogFilePath() !== null) {
            yield from DetectionStatus::getIndexedCases();

            return;
        }

        if ($this->logConfig->getUseGitHubAnnotationsLogger()) {
            yield DetectionStatus::ESCAPED->name => DetectionStatus::ESCAPED;
        }

        if ($this->logConfig->getGitlabLogFilePath() !== null) {
            yield DetectionStatus::ESCAPED->name => DetectionStatus::ESCAPED;
        }

        // Follows the logic in JsonLogger
        if ($this->logConfig->getJsonLogFilePath() !== null) {
            yield DetectionStatus::KILLED_BY_TESTS->name => DetectionStatus::KILLED_BY_TESTS;

            yield DetectionStatus::KILLED_BY_STATIC_ANALYSIS->name => DetectionStatus::KILLED_BY_STATIC_ANALYSIS;

            yield DetectionStatus::ESCAPED->name => DetectionStatus::ESCAPED;

            yield DetectionStatus::ERROR->name => DetectionStatus::ERROR;

            yield DetectionStatus::SYNTAX_ERROR->name => DetectionStatus::SYNTAX_ERROR;

            yield DetectionStatus::TIMED_OUT->name => DetectionStatus::TIMED_OUT;

            if (!$this->onlyCoveredMode) {
                yield DetectionStatus::NOT_COVERED->name => DetectionStatus::NOT_COVERED;
            }

            yield DetectionStatus::IGNORED->name => DetectionStatus::IGNORED;
        }

        // Follows the logic in TextFileLogger
        if ($this->logConfig->getTextLogFilePath() !== null) {
            yield DetectionStatus::ESCAPED->name => DetectionStatus::ESCAPED;

            yield DetectionStatus::TIMED_OUT->name => DetectionStatus::TIMED_OUT;

            yield DetectionStatus::SKIPPED->name => DetectionStatus::SKIPPED;

            yield DetectionStatus::SYNTAX_ERROR->name => DetectionStatus::SYNTAX_ERROR;

            if ($this->logVerbosity === LogVerbosity::DEBUG) {
                yield DetectionStatus::KILLED_BY_TESTS->name => DetectionStatus::KILLED_BY_TESTS;

                yield DetectionStatus::KILLED_BY_STATIC_ANALYSIS->name => DetectionStatus::KILLED_BY_STATIC_ANALYSIS;

                yield DetectionStatus::ERROR->name => DetectionStatus::ERROR;
            }

            if (!$this->onlyCoveredMode) {
                yield DetectionStatus::NOT_COVERED->name => DetectionStatus::NOT_COVERED;
            }

            yield DetectionStatus::IGNORED->name => DetectionStatus::IGNORED;
        }
    }
}
