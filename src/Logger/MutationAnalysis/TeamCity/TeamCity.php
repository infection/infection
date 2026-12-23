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

namespace Infection\Logger\MutationAnalysis\TeamCity;

use function array_keys;
use function array_map;
use function implode;
use Infection\Differ\Differ;
use Infection\Mutant\DetectionStatus;
use Infection\Mutant\MutantExecutionResult;
use function is_int;
use function is_string;
use function Safe\json_encode;
use function Safe\preg_replace;
use function sprintf;
use function str_contains;
use function str_replace;

/**
 * This is the basic TeamCity service. Its role is to write the TeamCity messages
 * without making any assumption about the support they will be written to.
 *
 * @phpstan-import-type TestClosingMessage from MessageName
 * @phpstan-type MessageAttributes = array<non-empty-string|int, string|int|float>
 *
 * @internal
 */
final readonly class TeamCity
{
    // `|` must be escaped FIRST to avoid double-escaping.
    private const array CHARACTERS_TO_ESCAPE = ['|', "'", "\n", "\r", '[', ']'];

    private const array ESCAPED_CHARACTERS = ['||', "|'", '|n', '|r', '|[', '|]'];

    private const string UNICODE_CHARACTER_REGEX = '/\\\\u(?<hexadecimalDigits>[0-9A-Fa-f]{4})/';

    public function __construct(
        private bool $timeoutsAsEscaped,
        private Differ $differ,
    ) {
    }

    /**
     * @param positive-int $count
     */
    public function testCount(int $count): string
    {
        return $this->write(
            MessageName::TEST_COUNT,
            ['count' => $count],
        );
    }

    public function testSuiteStarted(TestSuite $suite): string
    {
        return $this->write(
            MessageName::TEST_SUITE_STARTED,
            $suite->toAttributes() + [
                'parentNodeId' => '0',
                'locationHint' => sprintf(
                    'file://%s',
                    $suite->sourceFilePath,
                ),
            ],
        );
    }

    public function testSuiteFinished(TestSuite $suite): string
    {
        return $this->write(
            MessageName::TEST_SUITE_FINISHED,
            $suite->toAttributes(),
        );
    }

    public function testStarted(Test $test): string
    {
        return $this->write(
            MessageName::TEST_STARTED,
            $test->toAttributes() + [
                'parentNodeId' => $test->parentNodeId,
                'metainfo' => json_encode([
                    'mutationId' => $test->id,
                ]),
                'locationHint' => $test->locationHint,
            ],
        );
    }

    public function testIgnored(Test $test, string $message): string
    {
        return $this->write(
            MessageName::TEST_IGNORED,
            $test->toAttributes() + ['message' => $message],
        );
    }

    /**
     * @return list<string>
     */
    public function testFinished(
        Test $test,
        MutantExecutionResult $executionResult,
    ): array {
        $messageName = $this->mapExecutionResultToTestStatus($executionResult);
        $attributes = $test->toFinishedAttributes($executionResult);

        $logs = [];

        if ($messageName === MessageName::TEST_FINISHED) {
            // Emit a standard `##teamcity[testStdOut]` service message before the closing `testFinished`
            // event for the same name.
            // IntelliJ collects out=… into the test's stdout buffer and renders it in the output tab of
            // the selected test node. This works in any TeamCity consumer (TeamCity CI, PhpStorm, etc.).
            $logs[] = $this->write(
                MessageName::TEST_STDOUT,
                [
                    'name' => $attributes['name'],
                    'out' => $attributes['message'],
                ],
            );

            unset($attributes['message']);
            unset($attributes['details']);
        } elseif ($messageName === MessageName::TEST_FAILED) {
            $attributes = $this->replaceDetailsWithComparisonFailure($attributes, $executionResult);
        } else {
            unset($attributes['details']);
        }

        $logs[] = $this->write($messageName, $attributes);

        return $logs;
    }

    /**
     * @see https://www.jetbrains.com/help/teamcity/2025.07/service-messages.html#Service+Messages+Formats
     *
     * @param string|MessageAttributes $valueOrAttributes
     */
    public function write(
        MessageName $messageName,
        string|array $valueOrAttributes,
    ): string {
        return sprintf(
            '##teamcity[%s]' . "\n",
            implode(
                ' ',
                [
                    $messageName->value,
                    ...self::escape((array) $valueOrAttributes),
                ],
            ),
        );
    }

    /**
     * @param MessageAttributes $attributes
     *
     * @return MessageAttributes
     */
    private function replaceDetailsWithComparisonFailure(
        array $attributes,
        MutantExecutionResult $executionResult,
    ): array {
        unset($attributes['details']);

        [$from, $to] = $this->differ->diffToArray(
            from: $executionResult->getOriginalCode(),
            to: $executionResult->getMutatedCode(),
        );

        $attributes['type'] = 'comparisonFailure';
        $attributes['actual'] = $from;
        $attributes['expected'] = $to;

        return $attributes;
    }

    /**
     * @return TestClosingMessage
     */
    private function mapExecutionResultToTestStatus(MutantExecutionResult $executionResult): MessageName
    {
        $detectionStatus = $executionResult->getDetectionStatus();

        return match ($detectionStatus) {
            DetectionStatus::KILLED_BY_TESTS,
            DetectionStatus::KILLED_BY_STATIC_ANALYSIS,
            DetectionStatus::ERROR,
            DetectionStatus::SYNTAX_ERROR => MessageName::TEST_FINISHED,

            DetectionStatus::ESCAPED => MessageName::TEST_FAILED,

            DetectionStatus::SKIPPED,
            DetectionStatus::NOT_COVERED,
            DetectionStatus::IGNORED => MessageName::TEST_IGNORED,

            DetectionStatus::TIMED_OUT => $this->timeoutsAsEscaped
                ? MessageName::TEST_FAILED
                : MessageName::TEST_FINISHED,
        };
    }

    /**
     * @param array<non-empty-string|int, string|int|float> $values
     *
     * @return non-empty-string[]
     */
    private static function escape(array $values): array
    {
        return array_map(
            static function (string|int $key) use ($values): string {
                $value = $values[$key];

                return is_int($key)
                    ? self::escapeValue($value)
                    : sprintf(
                        '%s=%s',
                        $key,
                        self::escapeValue($value),
                    );
            },
            array_keys($values),
        );
    }

    /**
     * @return non-empty-string
     */
    private static function escapeValue(string|int|float $value): string
    {
        $escapedValue = str_replace(
            self::CHARACTERS_TO_ESCAPE,
            self::ESCAPED_CHARACTERS,
            (string) $value,
        );

        if (is_string($value) && str_contains($value, '\u')) {
            $escapedValue = preg_replace(
                self::UNICODE_CHARACTER_REGEX,
                '|0x$1',
                $escapedValue,
            );
        }

        return sprintf("'%s'", $escapedValue);
    }
}
