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

namespace Infection\Tests\TestFramework\Psalm\Mutant;

use Infection\Mutant\DetectionStatus;
use Infection\TestFramework\Psalm\Mutant\PsalmMutantDetectionStatusResolver;
use Infection\TestFramework\Psalm\Throwable\OverlayAnalysisUnavailable;
use Infection\Tests\TestFramework\Mutant\DetectionStatusScenario;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PsalmMutantDetectionStatusResolver::class)]
final class PsalmMutantDetectionStatusResolverTest extends TestCase
{
    private const string ANSWER_WITHOUT_NEW_ISSUE = '{"protocol":0,"new_issues":[]}' . "\n";

    private const string ANSWER_WITH_NEW_ERROR = '{"protocol":0,"new_issues":[{"severity":"info"},{"severity":"error","type":"InvalidReturnStatement"}]}' . "\n";

    private const string TIMEOUT_ANSWER = '{"protocol":0,"error":{"kind":"timeout","message":"The request did not finish in time"}}' . "\n";

    #[DataProvider('statusesProvider')]
    public function test_it_resolves_the_detection_status(DetectionStatusScenario $scenario): void
    {
        $resolver = new PsalmMutantDetectionStatusResolver();

        $actual = $resolver->resolve($scenario->stdout, $scenario->exitCode, $scenario->timedOut);

        $this->assertSame($scenario->expected, $actual);
    }

    /**
     * @return iterable<string, array{DetectionStatusScenario}>
     */
    public static function statusesProvider(): iterable
    {
        $escaped = DetectionStatusScenario::withTestData();
        $killed = $escaped->withExpected(DetectionStatus::KILLED_BY_STATIC_ANALYSIS);
        $timedOut = $escaped->withExpected(DetectionStatus::TIMED_OUT);

        yield 'timed out' => [$timedOut->withTimedOut(true)];

        yield 'timeout takes precedence over new errors' => [
            $timedOut
                ->withStdout(self::ANSWER_WITH_NEW_ERROR)
                ->withExitCode(2)
                ->withTimedOut(true),
        ];

        yield 'timeout of Psalm' => [
            $timedOut
                ->withStdout(self::TIMEOUT_ANSWER)
                ->withExitCode(255),
        ];

        yield 'timeout of Psalm after a PHP notice' => [
            $timedOut
                ->withStdout("\nNotice: something in /path/to/file.php on line 1\n" . self::TIMEOUT_ANSWER)
                ->withExitCode(255),
        ];

        yield 'no new issue' => [$escaped->withStdout(self::ANSWER_WITHOUT_NEW_ISSUE)];

        yield 'dry run' => [$escaped->withStdout('OK (0 tests, 0 assertions)')];

        yield 'new errors' => [
            $killed
                ->withStdout(self::ANSWER_WITH_NEW_ERROR)
                ->withExitCode(2),
        ];

        yield 'new errors after a PHP notice' => [
            $killed
                ->withStdout("\nNotice: something in /path/to/file.php on line 1\n" . self::ANSWER_WITH_NEW_ERROR)
                ->withExitCode(2),
        ];

        yield 'new errors before a PHP warning' => [
            $killed
                ->withStdout(self::ANSWER_WITH_NEW_ERROR . "\nWarning: something in Unknown on line 0\n")
                ->withExitCode(2),
        ];

        yield 'new errors before another line of JSON' => [
            $killed
                ->withStdout(self::ANSWER_WITH_NEW_ERROR . '{"message":"something"}')
                ->withExitCode(2),
        ];

        yield 'last of two answers' => [
            $killed
                ->withStdout(self::ANSWER_WITHOUT_NEW_ISSUE . self::ANSWER_WITH_NEW_ERROR)
                ->withExitCode(2),
        ];

        yield 'new errors with an exit code that a wrapper script lost' => [
            $killed
                ->withStdout(self::ANSWER_WITH_NEW_ERROR)
                ->withExitCode(0),
        ];

        yield 'exit code of new errors without a new issue' => [
            $escaped
                ->withStdout(self::ANSWER_WITHOUT_NEW_ISSUE)
                ->withExitCode(2),
        ];

        yield 'exit code of new errors with an info only' => [
            $escaped
                ->withStdout('{"protocol":0,"new_issues":[{"severity":"info"}]}')
                ->withExitCode(2),
        ];

        yield 'exit code of new errors with the output of a normal run' => [
            $escaped
                ->withStdout('[{"severity":"error","type":"InvalidReturnStatement"}]')
                ->withExitCode(2),
        ];

        yield 'exit code of new errors without a protocol version' => [
            $escaped
                ->withStdout('{"new_issues":[{"severity":"error"}]}')
                ->withExitCode(2),
        ];

        yield 'exit code of new errors with invalid issues' => [
            $escaped
                ->withStdout('{"protocol":0,"new_issues":["error"]}')
                ->withExitCode(2),
        ];

        yield 'exit code of new errors with an incomplete answer' => [
            $escaped
                ->withStdout('{"protocol":0,"new_issues":[{"severity":"error"')
                ->withExitCode(2),
        ];

        yield 'exit code of new errors without output' => [$escaped->withExitCode(2)];

        yield 'failure without details' => [
            $escaped
                ->withStdout('{"protocol":0,"error":"timeout"}')
                ->withExitCode(255),
        ];

        foreach (['unsupported', 'invalid_overlay', 'worker_failed', 'memory_limit'] as $kind) {
            yield "no answer for this mutant: {$kind}" => [
                $escaped
                    ->withStdout('{"protocol":0,"error":{"kind":"' . $kind . '","message":"Something"}}')
                    ->withExitCode(255),
            ];
        }

        yield 'crash without output' => [$escaped->withExitCode(255)];

        yield 'signal' => [$escaped->withExitCode(137)];

        yield 'unknown exit code' => [$escaped->withExitCode(null)];
    }

    #[DataProvider('setupFailuresProvider')]
    public function test_it_stops_the_run_when_psalm_cannot_answer_for_any_mutant(
        string $stdout,
        int $exitCode,
        string $expectedMessage,
    ): void {
        $resolver = new PsalmMutantDetectionStatusResolver();

        $this->expectException(OverlayAnalysisUnavailable::class);
        $this->expectExceptionMessage($expectedMessage);

        $resolver->resolve($stdout, $exitCode, false);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function setupFailuresProvider(): iterable
    {
        foreach (['config', 'invalid_request', 'references_not_recorded', 'references_stale', 'project_changed'] as $kind) {
            yield $kind => [
                '{"protocol":0,"error":{"kind":"' . $kind . '","message":"The reason"}}' . "\n",
                255,
                "Psalm cannot analyse the mutants ({$kind}): The reason",
            ];
        }

        yield 'exit code that a wrapper script lost' => [
            '{"protocol":0,"error":{"kind":"invalid_request","message":"The reason"}}' . "\n",
            0,
            'Psalm cannot analyse the mutants (invalid_request): The reason',
        ];

        yield 'failure without a message' => [
            '{"protocol":0,"error":{"kind":"config"}}' . "\n",
            255,
            'Psalm cannot analyse the mutants (config): no message',
        ];

        yield 'another protocol version' => [
            '{"protocol":1,"new_issues":[{"severity":"error"}]}' . "\n",
            2,
            'Psalm answers with version 1 of its overlay protocol',
        ];
    }
}
