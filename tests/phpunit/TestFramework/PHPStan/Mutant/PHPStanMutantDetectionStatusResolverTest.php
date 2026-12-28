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

namespace Infection\Tests\TestFramework\PHPStan\Mutant;

use Infection\Mutant\DetectionStatus;
use Infection\TestFramework\PHPStan\Mutant\PHPStanMutantDetectionStatusResolver;
use Infection\Tests\TestFramework\Mutant\DetectionStatusScenario;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PHPStanMutantDetectionStatusResolver::class)]
final class PHPStanMutantDetectionStatusResolverTest extends TestCase
{
    private const string JSON_REPORT = <<<'JSON'
        {
            "totals": {
                "errors": 0,
                "file_errors": 1
            },
            "files": {
                "/path/to/A.php": {
                    "errors": 1,
                    "messages": [
                        {
                            "message": "Method A::f() should return int but returns string.",
                            "line": 2,
                            "ignorable": true,
                            "identifier": "return.type"
                        }
                    ]
                }
            },
            "errors": []
        }
        JSON;

    #[DataProvider('statusesProvider')]
    public function test_it_resolves_the_detection_status(DetectionStatusScenario $scenario): void
    {
        $resolver = new PHPStanMutantDetectionStatusResolver();

        $actual = $resolver->resolve($scenario->stdout, $scenario->exitCode, $scenario->timedOut);

        $this->assertSame($scenario->expected, $actual);
    }

    /**
     * @return iterable<string, array{DetectionStatusScenario}>
     */
    public static function statusesProvider(): iterable
    {
        $baseScenario = DetectionStatusScenario::withTestData();

        yield 'unknown exit code' => [
            $baseScenario
                ->withStdout(self::JSON_REPORT)
                ->withExitCode(null)
                ->withExpected(DetectionStatus::KILLED_BY_STATIC_ANALYSIS),
        ];

        yield 'timeout takes precedence over process error' => [
            $baseScenario
                ->withExitCode(101)
                ->withTimedOut(timedOut: true)
                ->withExpected(DetectionStatus::TIMED_OUT),
        ];

        yield 'timed out' => [
            $baseScenario
                ->withTimedOut(timedOut: true)
                ->withExpected(DetectionStatus::TIMED_OUT),
        ];

        yield 'process error' => [
            $baseScenario
                ->withExitCode(101)
                ->withExpected(DetectionStatus::ERROR),
        ];

        yield 'escaped' => [
            $baseScenario->withExpected(DetectionStatus::ESCAPED),
        ];

        yield 'process error takes precedence over a report' => [
            $baseScenario
                ->withStdout(self::JSON_REPORT)
                ->withExitCode(101)
                ->withExpected(DetectionStatus::ERROR),
        ];

        yield 'crash without a report' => [
            $baseScenario
                ->withExitCode(1)
                ->withExpected(DetectionStatus::ERROR),
        ];

        yield 'killed by static analysis' => [
            $baseScenario
                ->withStdout(self::JSON_REPORT)
                ->withExitCode(1)
                ->withExpected(DetectionStatus::KILLED_BY_STATIC_ANALYSIS),
        ];

        yield 'killed by static analysis with text printed before the report' => [
            $baseScenario
                ->withStdout("Text from a bootstrap file\n" . self::JSON_REPORT)
                ->withExitCode(1)
                ->withExpected(DetectionStatus::KILLED_BY_STATIC_ANALYSIS),
        ];

        yield 'killed by static analysis with a user-defined error format' => [
            $baseScenario
                ->withStdout('/path/to/A.php:2:Method A::f() should return int but returns string.')
                ->withExitCode(1)
                ->withExpected(DetectionStatus::KILLED_BY_STATIC_ANALYSIS),
        ];

        yield 'highest standard error code' => [
            $baseScenario
                ->withStdout(self::JSON_REPORT)
                ->withExitCode(100)
                ->withExpected(DetectionStatus::KILLED_BY_STATIC_ANALYSIS),
        ];
    }
}
