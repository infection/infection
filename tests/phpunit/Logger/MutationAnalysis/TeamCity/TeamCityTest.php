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

namespace Infection\Tests\Logger\MutationAnalysis\TeamCity;

use Infection\Logger\MutationAnalysis\TeamCity\MessageName;
use Infection\Logger\MutationAnalysis\TeamCity\TeamCity;
use Infection\Logger\MutationAnalysis\TeamCity\Test;
use Infection\Logger\MutationAnalysis\TeamCity\TestSuite;
use Infection\Mutant\DetectionStatus;
use Infection\Mutant\MutantExecutionResult;
use Infection\Mutator\Boolean\LogicalAnd as LogicalAndMutator;
use Infection\Process\MutantProcess;
use Infection\Testing\MutatorName;
use Infection\Testing\SingletonContainer;
use Infection\Tests\Mutant\MutantBuilder;
use Infection\Tests\Mutant\MutantExecutionResultBuilder;
use Infection\Tests\Mutation\MutationBuilder;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function sprintf;
use Symfony\Component\Process\Process;

#[CoversClass(TeamCity::class)]
#[CoversClass(TestSuite::class)]
#[CoversClass(Test::class)]
final class TeamCityTest extends TestCase
{
    private TeamCity $teamcity;

    #[Override]
    protected function setUp(): void
    {
        $this->teamcity = new TeamCity(
            timeoutsAsEscaped: false,
            differ: SingletonContainer::getContainer()->getDiffer(),
        );
    }

    /**
     * @param string|array<non-empty-string|int, string|int|float> $valueOrAttributes
     */
    #[DataProvider('messageProvider')]
    public function test_it_can_write_a_message(
        MessageName $messageName,
        string|array $valueOrAttributes,
        string $expected,
    ): void {
        $actual = $this->teamcity->write(
            $messageName,
            $valueOrAttributes,
        );

        $this->assertSame($expected, $actual);
    }

    public static function messageProvider(): iterable
    {
        yield 'single-attribute message' => [
            MessageName::TEST_COUNT,
            'value',
            "##teamcity[testCount 'value']\n",
        ];

        yield 'multiple-attribute message' => [
            MessageName::TEST_COUNT,
            ['name1' => 'value1', 'name2' => 'value2'],
            "##teamcity[testCount name1='value1' name2='value2']\n",
        ];

        yield '[escape] apostrophe' => [
            MessageName::TEST_COUNT,
            "'",
            "##teamcity[testCount '|'']\n",
        ];

        yield '[escape] line feed' => [
            MessageName::TEST_COUNT,
            "\n",
            "##teamcity[testCount '|n']\n",
        ];

        yield '[escape] carriage return' => [
            MessageName::TEST_COUNT,
            "\r",
            "##teamcity[testCount '|r']\n",
        ];

        yield '[escape] vertical bar' => [
            MessageName::TEST_COUNT,
            '|',
            "##teamcity[testCount '||']\n",
        ];

        yield '[escape] opening bracket' => [
            MessageName::TEST_COUNT,
            '[',
            "##teamcity[testCount '|[']\n",
        ];

        yield '[escape] closing bracket' => [
            MessageName::TEST_COUNT,
            ']',
            "##teamcity[testCount '|]']\n",
        ];

        yield '[escape] message with escaped characters' => [
            MessageName::TEST_COUNT,
            '\'\u99AA[||]\u00FF',
            "##teamcity[testCount '|'|0x99AA|[|||||]|0x00FF']\n",
        ];

        yield '[escape] numeric value (int)' => [
            MessageName::TEST_COUNT,
            ['count' => 42],
            "##teamcity[testCount count='42']\n",
        ];

        yield '[escape] numeric value (float)' => [
            MessageName::TEST_COUNT,
            ['duration' => 3.14],
            "##teamcity[testCount duration='3.14']\n",
        ];
    }

    #[DataProvider('startedProvider')]
    public function test_it_can_write_a_test_started_message(
        Test $test,
        string $expected,
    ): void {
        $actual = $this->teamcity->testStarted($test);

        $this->assertSame($expected, $actual);
    }

    // We cannot use "testStartedProvider" here, PHPUnit would otherwise understand it as a test.
    public static function startedProvider(): iterable
    {
        yield [
            new Test(
                id: '49a5dfcd2f4a0b33d4a02e662812af55',
                name: 'MutatorName (49a5dfcd2f4a0b33d4a02e662812af55)',
                locationHint: 'infection:///path/to/project/src/source.php:1-3',
                nodeId: 'A1',
                parentNodeId: 'A',
            ),
            "##teamcity[testStarted name='MutatorName (49a5dfcd2f4a0b33d4a02e662812af55)' nodeId='A1' parentNodeId='A' metainfo='{\"mutationId\":\"49a5dfcd2f4a0b33d4a02e662812af55\"}' locationHint='infection:///path/to/project/src/source.php:1-3']\n",
        ];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('executionResultProvider')]
    public function test_it_can_map_the_execution_result_to_a_finished_test(
        bool $timeoutsAsEscaped,
        Test $test,
        MutantExecutionResult $executionResult,
        array $expected,
    ): void {
        $teamCity = new TeamCity(
            $timeoutsAsEscaped,
            differ: SingletonContainer::getContainer()->getDiffer(),
        );

        $actual = $teamCity->testFinished($test, $executionResult);

        $this->assertSame($expected, $actual);
    }

    public static function executionResultProvider(): iterable
    {
        $nominalTest = new Test(
            id: 'mutantHash',
            name: sprintf('%s (mutantHash)', LogicalAndMutator::class),
            locationHint: 'infection:///path/to/project/src/source.php:1-3',
            nodeId: '1A',
            parentNodeId: 'A',
        );

        $mutationDiff = <<<'PHP_DIFF'
            --- Original
            +++ Mutated
            @@ @@
            -$a = 10;
            +$a = 20;
            PHP_DIFF;

        $nominalExecutionResultBuilder = MutantExecutionResultBuilder::withMinimalTestData()
            ->withMutatorClass(LogicalAndMutator::class)
            ->withMutatorName(MutatorName::getName(LogicalAndMutator::class))
            ->withMutantHash('mutantHash')
            ->withDetectionStatus(DetectionStatus::KILLED_BY_TESTS)
            ->withMutantDiff($mutationDiff)
            ->withEvaluationHistory([self::createAttemptWithWallTime(3.0)])
        ;

        $expectedMessage = 'Mutator: LogicalAnd|nMutation ID: mutantHash|nMutation result: killed by tests';

        yield 'nominal' => [
            false,
            $nominalTest,
            $nominalExecutionResultBuilder
                ->build(),
            self::createFinishedTestLogs($expectedMessage, '3000'),
        ];

        $timedOutMessage = 'Mutator: LogicalAnd|nMutation ID: mutantHash|nMutation result: timed out';

        yield 'timed-out with timeouts NOT counting as escaped' => [
            false,
            $nominalTest,
            $nominalExecutionResultBuilder
                ->withDetectionStatus(DetectionStatus::TIMED_OUT)
                ->build(),
            self::createFinishedTestLogs($timedOutMessage, '3000'),
        ];

        yield 'timed-out with timeouts counting as escaped' => [
            true,
            $nominalTest,
            $nominalExecutionResultBuilder
                ->withDetectionStatus(DetectionStatus::TIMED_OUT)
                ->build(),
            [
                "##teamcity[testFailed name='Infection\\Mutator\\Boolean\\LogicalAnd (mutantHash)' nodeId='1A' message='{$timedOutMessage}' duration='3000' type='comparisonFailure' actual='<?php \$a = 1;' expected='<?php \$a = 2;']\n",
            ],
        ];

        yield 'with an evaluation process that took some time' => [
            false,
            $nominalTest,
            $nominalExecutionResultBuilder
                ->withEvaluationHistory([self::createAttemptWithWallTime(5.772644996643066)])
                ->build(),
            self::createFinishedTestLogs($expectedMessage, '5773'),
        ];

        yield 'with an evaluation process that took some time (round half to upper)' => [
            false,
            $nominalTest,
            $nominalExecutionResultBuilder
                ->withEvaluationHistory([self::createAttemptWithWallTime(5.7725)])
                ->build(),
            self::createFinishedTestLogs($expectedMessage, '5773'),
        ];

        yield 'with an attempt taking zero wall time' => [
            false,
            $nominalTest,
            $nominalExecutionResultBuilder
                ->withEvaluationHistory([self::createAttemptWithWallTime(0.0)])
                ->build(),
            self::createFinishedTestLogs($expectedMessage, '0'),
        ];

        yield 'with an evaluation process that rounds down (fractional ms < 0.5)' => [
            false,
            $nominalTest,
            $nominalExecutionResultBuilder
                ->withEvaluationHistory([self::createAttemptWithWallTime(5.7721)])
                ->build(),
            self::createFinishedTestLogs($expectedMessage, '5772'),
        ];

        yield 'killed by static analysis' => [
            false,
            $nominalTest,
            $nominalExecutionResultBuilder
                ->withDetectionStatus(DetectionStatus::KILLED_BY_STATIC_ANALYSIS)
                ->build(),
            self::createFinishedTestLogs(
                'Mutator: LogicalAnd|nMutation ID: mutantHash|nMutation result: killed by SA',
                '3000',
            ),
        ];

        yield 'error' => [
            false,
            $nominalTest,
            $nominalExecutionResultBuilder
                ->withDetectionStatus(DetectionStatus::ERROR)
                ->build(),
            self::createFinishedTestLogs(
                'Mutator: LogicalAnd|nMutation ID: mutantHash|nMutation result: error',
                '3000',
            ),
        ];

        yield 'syntax error' => [
            false,
            $nominalTest,
            $nominalExecutionResultBuilder
                ->withDetectionStatus(DetectionStatus::SYNTAX_ERROR)
                ->build(),
            self::createFinishedTestLogs(
                'Mutator: LogicalAnd|nMutation ID: mutantHash|nMutation result: syntax error',
                '3000',
            ),
        ];

        yield 'escaped' => [
            false,
            $nominalTest,
            $nominalExecutionResultBuilder
                ->withDetectionStatus(DetectionStatus::ESCAPED)
                ->build(),
            [
                "##teamcity[testFailed name='Infection\\Mutator\\Boolean\\LogicalAnd (mutantHash)' nodeId='1A' message='Mutator: LogicalAnd|nMutation ID: mutantHash|nMutation result: escaped' duration='3000' type='comparisonFailure' actual='<?php \$a = 1;' expected='<?php \$a = 2;']\n",
            ],
        ];

        yield 'skipped' => [
            false,
            $nominalTest,
            $nominalExecutionResultBuilder
                ->withDetectionStatus(DetectionStatus::SKIPPED)
                ->withEvaluationHistory([])
                ->build(),
            [
                "##teamcity[testIgnored name='Infection\\Mutator\\Boolean\\LogicalAnd (mutantHash)' nodeId='1A' message='Mutator: LogicalAnd|nMutation ID: mutantHash|nMutation result: skipped' duration='0']\n",
            ],
        ];

        yield 'not covered' => [
            false,
            $nominalTest,
            $nominalExecutionResultBuilder
                ->withDetectionStatus(DetectionStatus::NOT_COVERED)
                ->withEvaluationHistory([])
                ->build(),
            [
                "##teamcity[testIgnored name='Infection\\Mutator\\Boolean\\LogicalAnd (mutantHash)' nodeId='1A' message='Mutator: LogicalAnd|nMutation ID: mutantHash|nMutation result: not covered' duration='0']\n",
            ],
        ];

        yield 'ignored' => [
            false,
            $nominalTest,
            $nominalExecutionResultBuilder
                ->withDetectionStatus(DetectionStatus::IGNORED)
                ->withEvaluationHistory([])
                ->build(),
            [
                "##teamcity[testIgnored name='Infection\\Mutator\\Boolean\\LogicalAnd (mutantHash)' nodeId='1A' message='Mutator: LogicalAnd|nMutation ID: mutantHash|nMutation result: ignored' duration='0']\n",
            ],
        ];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('combinedEvaluationResultProvider')]
    public function test_it_reports_the_combined_wall_time_of_all_evaluation_processes(
        DetectionStatus $status,
        array $expected,
    ): void {
        $test = new Test(
            id: 'mutantHash',
            name: 'For_ mutant',
            locationHint: 'infection:///path/to/source.php::2-4',
            nodeId: '1A',
            parentNodeId: 'A',
        );

        $mutation = MutationBuilder::withMinimalTestData()
            ->withHash($test->id)
            ->build()
        ;
        $mutant = MutantBuilder::withMinimalTestData()
            ->withMutation($mutation)
            ->build()
        ;

        $phpUnit = $this->createConfiguredStub(
            MutantProcess::class,
            [
                'getWallTimeInSeconds' => 0.8,
                'getFinishedAt' => 10.8,
            ],
        );
        $phpStan = $this->createConfiguredStub(
            MutantProcess::class,
            [
                'getProcess' => new Process(['phpstan']),
                'getResultOutput' => '',
                'getWallTimeInSeconds' => 0.2,
                'getFinishedAt' => 11.3,
            ],
        );

        $result = MutantExecutionResult::createFromEvaluation(
            $mutant,
            $status,
            [$phpUnit, $phpStan],
            scheduledAt: 10.0,
        );

        $actual = $this->teamcity->testFinished($test, $result);

        $this->assertSame($expected, $actual);
    }

    public static function combinedEvaluationResultProvider(): iterable
    {
        yield 'killed by static analysis' => [
            DetectionStatus::KILLED_BY_STATIC_ANALYSIS,
            [
                "##teamcity[testStdOut name='For_ mutant' out='Mutator: For_|nMutation ID: mutantHash|nMutation result: killed by SA']\n",
                "##teamcity[testFinished name='For_ mutant' nodeId='1A' duration='1000']\n",
            ],
        ];

        yield 'escaped both evaluators' => [
            DetectionStatus::ESCAPED,
            [
                "##teamcity[testFailed name='For_ mutant' nodeId='1A' message='Mutator: For_|nMutation ID: mutantHash|nMutation result: escaped' duration='1000' type='comparisonFailure' actual='<?php \$a = 1;' expected='<?php \$a = 2;']\n",
            ],
        ];
    }

    private static function createAttemptWithWallTime(float $wallTimeInSeconds): MutantProcess
    {
        return self::createConfiguredStub(MutantProcess::class, ['getWallTimeInSeconds' => $wallTimeInSeconds]);
    }

    /**
     * @return list<string>
     */
    private static function createFinishedTestLogs(string $message, string $duration): array
    {
        return [
            "##teamcity[testStdOut name='Infection\\Mutator\\Boolean\\LogicalAnd (mutantHash)' out='{$message}']\n",
            "##teamcity[testFinished name='Infection\\Mutator\\Boolean\\LogicalAnd (mutantHash)' nodeId='1A' duration='{$duration}']\n",
        ];
    }
}
