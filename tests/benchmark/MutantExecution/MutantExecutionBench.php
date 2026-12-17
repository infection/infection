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

namespace Infection\Benchmark\MutantExecution;

use Closure;
use function count;
use Infection\Metrics\ResultsCollector;
use Infection\Mutant\DetectionStatus;
use Infection\Mutant\MutantExecutionResult;
use PhpBench\Attributes\AfterMethods;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\Iterations;
use PhpBench\Attributes\ParamProviders;
use PhpBench\Attributes\Revs;
use function str_repeat;
use Webmozart\Assert\Assert;

/**
 * @phpstan-type Output array{stdout: non-negative-int, stderr: non-negative-int}
 * @phpstan-type Scenario array{firstAttempt: Output, followUp?: Output}
 */
#[BeforeMethods('setUp')]
#[AfterMethods('tearDown')]
#[Iterations(3)]
#[Revs(1)]
final class MutantExecutionBench
{
    /**
     * @var Closure(positive-int): ResultsCollector
     */
    private Closure $main;

    // PHPBench measures final memory after tearDown(). Keep the results alive until then.
    private ResultsCollector $collector;

    /**
     * @var positive-int
     */
    private int $count;

    /**
     * @param Scenario $params
     */
    public function setUp(array $params): void
    {
        /** @var Closure(Output, ?Output): (Closure(positive-int): ResultsCollector) $createMain */
        $createMain = require __DIR__ . '/create-main.php';

        $this->main = $createMain(
            $params['firstAttempt'],
            $params['followUp'] ?? null,
        );
    }

    /**
     * @param Scenario $params
     */
    public function tearDown(array $params): void
    {
        $results = $this->collector->getAllExecutionResults();
        Assert::count($results, $this->count, 'The runner did not complete every mutant.');

        $expectedOutputs = self::getExpectedOutputs($params);

        foreach ($results as $result) {
            self::assertEvaluationHistory($result, $expectedOutputs);
        }
    }

    #[ParamProviders('provideScenarios')]
    public function bench100(): void
    {
        $this->count = 100;
        $this->collector = ($this->main)($this->count);
    }

    #[ParamProviders('provideScenarios')]
    public function bench1000(): void
    {
        $this->count = 1000;
        $this->collector = ($this->main)($this->count);
    }

    /**
     * @return iterable<string, Scenario>
     */
    public static function provideScenarios(): iterable
    {
        yield 'Empty output' => [
            'firstAttempt' => ['stdout' => 0, 'stderr' => 0],
        ];

        yield '1 KiB stdout' => [
            'firstAttempt' => ['stdout' => 1024, 'stderr' => 0],
        ];

        yield '8 KiB stdout' => [
            'firstAttempt' => ['stdout' => 8192, 'stderr' => 0],
        ];

        yield '8 KiB stdout + 8 KiB stderr' => [
            'firstAttempt' => ['stdout' => 8192, 'stderr' => 8192],
        ];

        yield '8 KiB then 8 KiB stdout' => [
            'firstAttempt' => ['stdout' => 8192, 'stderr' => 0],
            'followUp' => ['stdout' => 8192, 'stderr' => 0],
        ];

        yield '8 KiB then 8 KiB stdout + 8 KiB stderr' => [
            'firstAttempt' => ['stdout' => 8192, 'stderr' => 0],
            'followUp' => ['stdout' => 8192, 'stderr' => 8192],
        ];
    }

    /**
     * @param Scenario $params
     *
     * @return non-empty-list<string>
     */
    private static function getExpectedOutputs(array $params): array
    {
        $expectedOutputs = [str_repeat('0', $params['firstAttempt']['stdout'])];

        if (isset($params['followUp'])) {
            $stdout = str_repeat('0', $params['followUp']['stdout']);
            $stderr = str_repeat('0', $params['followUp']['stderr']);
            $expectedOutputs[] = $stdout !== '' && $stderr !== ''
                ? $stdout . "\n\n" . $stderr
                : $stdout . $stderr;
        }

        return $expectedOutputs;
    }

    /**
     * @param non-empty-list<string> $expectedOutputs
     */
    private static function assertEvaluationHistory(MutantExecutionResult $result, array $expectedOutputs): void
    {
        $history = $result->getEvaluationHistory();
        Assert::count($history, count($expectedOutputs), 'Unexpected number of completed attempts.');

        foreach ($history as $index => $attempt) {
            Assert::same($attempt->getResult(), DetectionStatus::ESCAPED, 'The output command failed.');
            Assert::same(
                $attempt->getResultOutput(),
                $expectedOutputs[$index],
                'The reported output does not match the expected streams.',
            );
        }
    }
}
