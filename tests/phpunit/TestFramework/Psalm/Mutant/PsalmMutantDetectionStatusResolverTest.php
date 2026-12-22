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
use Infection\Tests\TestFramework\Mutant\DetectionStatusScenario;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PsalmMutantDetectionStatusResolver::class)]
final class PsalmMutantDetectionStatusResolverTest extends TestCase
{
    private const string ANSWER_WITH_NEW_ERROR = '{"protocol":0,"new_issues":[{"severity":"error","type":"InvalidReturnStatement"}]}';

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
        $baseScenario = DetectionStatusScenario::withTestData();

        yield 'timed out' => [
            $baseScenario
                ->withTimedOut(true)
                ->withExpected(DetectionStatus::TIMED_OUT),
        ];

        yield 'timeout takes precedence over new errors' => [
            $baseScenario
                ->withStdout(self::ANSWER_WITH_NEW_ERROR)
                ->withExitCode(2)
                ->withTimedOut(true)
                ->withExpected(DetectionStatus::TIMED_OUT),
        ];

        yield 'no new error' => [
            $baseScenario
                ->withStdout('{"protocol":0,"new_issues":[]}')
                ->withExpected(DetectionStatus::ESCAPED),
        ];

        yield 'new errors' => [
            $baseScenario
                ->withStdout(self::ANSWER_WITH_NEW_ERROR)
                ->withExitCode(2)
                ->withExpected(DetectionStatus::KILLED_BY_STATIC_ANALYSIS),
        ];

        yield 'new errors from another protocol version' => [
            $baseScenario
                ->withStdout('{"protocol":1,"new_issues":[{"severity":"error"}]}')
                ->withExitCode(2)
                ->withExpected(DetectionStatus::KILLED_BY_STATIC_ANALYSIS),
        ];

        yield 'exit code of new errors with the output of a normal run' => [
            $baseScenario
                ->withStdout('[{"severity":"error","type":"InvalidReturnStatement"}]')
                ->withExitCode(2)
                ->withExpected(DetectionStatus::ERROR),
        ];

        yield 'exit code of new errors without a protocol version' => [
            $baseScenario
                ->withStdout('{"new_issues":[{"severity":"error"}]}')
                ->withExitCode(2)
                ->withExpected(DetectionStatus::ERROR),
        ];

        yield 'exit code of new errors without a list of issues' => [
            $baseScenario
                ->withStdout('{"protocol":0}')
                ->withExitCode(2)
                ->withExpected(DetectionStatus::ERROR),
        ];

        yield 'exit code of new errors with a scalar' => [
            $baseScenario
                ->withStdout('2')
                ->withExitCode(2)
                ->withExpected(DetectionStatus::ERROR),
        ];

        yield 'exit code of new errors without output' => [
            $baseScenario
                ->withExitCode(2)
                ->withExpected(DetectionStatus::ERROR),
        ];

        yield 'timeout of Psalm' => [
            $baseScenario
                ->withStdout('{"protocol":0,"error":{"kind":"timeout","message":"The request did not finish in time"}}')
                ->withExitCode(255)
                ->withExpected(DetectionStatus::TIMED_OUT),
        ];

        yield 'no answer' => [
            $baseScenario
                ->withStdout('{"protocol":0,"error":{"kind":"references_stale","message":"The reference index is out of date"}}')
                ->withExitCode(255)
                ->withExpected(DetectionStatus::ERROR),
        ];

        yield 'error without a kind' => [
            $baseScenario
                ->withStdout('{"protocol":0,"error":"timeout"}')
                ->withExitCode(255)
                ->withExpected(DetectionStatus::ERROR),
        ];

        yield 'crash without output' => [
            $baseScenario
                ->withExitCode(255)
                ->withExpected(DetectionStatus::ERROR),
        ];

        yield 'answer with an unexpected exit code' => [
            $baseScenario
                ->withStdout(self::ANSWER_WITH_NEW_ERROR)
                ->withExitCode(1)
                ->withExpected(DetectionStatus::ERROR),
        ];

        yield 'signal' => [
            $baseScenario
                ->withExitCode(137)
                ->withExpected(DetectionStatus::ERROR),
        ];

        yield 'unknown exit code' => [
            $baseScenario
                ->withExitCode(null)
                ->withExpected(DetectionStatus::ERROR),
        ];
    }
}
