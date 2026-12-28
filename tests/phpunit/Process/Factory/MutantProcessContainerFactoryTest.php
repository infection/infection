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

namespace Infection\Tests\Process\Factory;

use Infection\AbstractTestFramework\Coverage\TestLocation;
use Infection\AbstractTestFramework\TestFrameworkAdapter;
use Infection\Mutant\DetectionStatus;
use Infection\Mutation\Mutation;
use Infection\Mutator\Loop\For_;
use Infection\PhpParser\MutatedNode;
use Infection\Process\DryRunProcess;
use Infection\Process\Factory\MutantProcessContainerFactory;
use Infection\Process\MutantProcess;
use Infection\TestFramework\Common\Process\DryRunAwareProcessFactory;
use Infection\TestFramework\Common\Process\ProcessFactory;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use Infection\Testing\MutatorName;
use Infection\Testing\TestFramework\Debug\FixedMutantProcessDetectionStatusResolver;
use Infection\Tests\Fixtures\Event\EventDispatcherCollector;
use Infection\Tests\Mutant\MutantBuilder;
use Infection\Tests\TestingUtility\Mutant\InspectsMutantProcess;
use PhpParser\Node;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use WeakReference;

#[AllowMockObjectsWithoutExpectations]
#[CoversClass(MutantProcessContainerFactory::class)]
final class MutantProcessContainerFactoryTest extends TestCase
{
    use InspectsMutantProcess;

    #[DataProvider('timeoutDataProvider')]
    public function test_it_creates_a_process_with_timeout(
        float $expectedProcessTimeout,
        float $testLocationExecutionTime,
        int $processFactoryTimeout,
        bool $dryRun = false,
    ): void {
        $mutant = MutantBuilder::withMinimalTestData()
            ->withMutantFilePath($mutantFilePath = '/path/to/mutant')
            ->withMutation(new Mutation(
                $originalFilePath = 'path/to/Foo.php',
                [],
                For_::class,
                MutatorName::getName(For_::class),
                [
                    'startLine' => $originalStartingLine = 10,
                    'endLine' => 15,
                    'startTokenPos' => 0,
                    'endTokenPos' => 8,
                    'startFilePos' => 2,
                    'endFilePos' => 4,
                ],
                'Unknown',
                MutatedNode::wrap(new Node\Stmt\Nop()),
                0,
                $tests = [
                    new TestLocation(
                        'FooTest::test_it_can_instantiate',
                        '/path/to/acme/FooTest.php',
                        $testLocationExecutionTime,
                    ),
                ],
                [],
                '',
            ))
            ->withMutatedCode('killed#0')
            ->withDiff($mutantDiff = <<<'DIFF'
                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'killed#0';

                DIFF)
            ->withPrettyPrintedOriginalCode('<?php $a = 1;')
            ->build()
        ;

        $testFrameworkExtraOptions = '--verbose';

        $testFrameworkAdapterMock = $this->createMock(TestFrameworkAdapter::class);
        $testFrameworkAdapterMock
            ->method('getMutantCommandLine')
            ->with(
                $tests,
                $mutantFilePath,
                $this->isString(),
                $originalFilePath,
                $testFrameworkExtraOptions,
            )
            ->willReturn(['/usr/bin/php', 'bin/phpunit', '--filter', '/path/to/acme/FooTest.php'])
        ;

        $eventDispatcher = new EventDispatcherCollector();

        $factory = new MutantProcessContainerFactory(
            $processFactoryTimeout,
            new DryRunAwareProcessFactory($dryRun),
        );

        $container = $factory->create(
            $testFrameworkAdapterMock,
            $mutant,
            $this->createStub(MutantProcessDetectionStatusResolver::class),
            $testFrameworkExtraOptions,
        );

        $attempt = $container->getCurrent();
        $this->assertInstanceOf(MutantProcess::class, $attempt);
        $process = self::getConfiguredProcess($attempt);

        $this->assertContains($process->getCommandLine(), [
            "'/usr/bin/php' 'bin/phpunit' '--filter' '/path/to/acme/FooTest.php'",
            // Windows variants
            '"/usr/bin/php" "bin/phpunit" --filter "/path/to/acme/FooTest.php"',
            '/usr/bin/php bin/phpunit --filter /path/to/acme/FooTest.php',
        ]);

        $expectedProcessClass = $dryRun
            ? DryRunProcess::class
            : Process::class;
        $processClass = $process::class;

        $this->assertSame($expectedProcessTimeout, $process->getTimeout());
        $this->assertSame(['SHELL_VERBOSITY' => '0'], $process->getEnv());
        $this->assertSame($expectedProcessClass, $processClass);

        $this->assertSame($mutant, $container->getMutant());
        $this->assertFalse($attempt->isTimedOut());

        $this->assertSame([], $eventDispatcher->getEvents());
    }

    public static function timeoutDataProvider(): iterable
    {
        yield 'minimum timeout on a fast test' => [5.05, 0.01, 90];

        yield 'allows 5x more time than test-execution' => [30.0, 5.0, 90];

        yield 'slow tests do not get more time than factory-timeout' => [40.0, 10.0, 40];

        yield 'dry runs preserve the calculated timeout' => [30.0, 5.0, 90, true];
    }

    public function test_the_container_releases_the_subprocess_when_the_attempt_finishes(): void
    {
        $factory = new MutantProcessContainerFactory(30.0, new DryRunAwareProcessFactory(isDryRun: true));

        $container = $factory->create(
            $this->createStub(TestFrameworkAdapter::class),
            MutantBuilder::withMinimalTestData()->build(),
            new FixedMutantProcessDetectionStatusResolver(DetectionStatus::ESCAPED),
        );

        $mutantProcess = $container->getCurrent();
        $reference = WeakReference::create(self::getConfiguredProcess($mutantProcess));

        $mutantProcess->start([]);
        $mutantProcess->markAsFinished(1.0);

        $this->assertNull($reference->get());
        $this->assertSame(DryRunProcess::PASSING_TEST_OUTPUT, $container->getCurrent()->getResultOutput());
    }

    public function test_it_reports_only_standard_output_for_test_suite_evaluations(): void
    {
        $expected = 'test output';

        $process = $this->createConfiguredStub(
            Process::class,
            [
                'getOutput' => $expected,
                'getErrorOutput' => 'diagnostic',
            ],
        );

        $processFactory = $this->createStub(ProcessFactory::class);
        $processFactory
            ->method('create')
            ->willReturn($process)
        ;

        $factory = new MutantProcessContainerFactory(30.0, $processFactory);

        $container = $factory->create(
            $this->createStub(TestFrameworkAdapter::class),
            MutantBuilder::withMinimalTestData()->build(),
            new FixedMutantProcessDetectionStatusResolver(DetectionStatus::ESCAPED),
        );

        $mutantProcess = $container->getCurrent();
        $mutantProcess->markAsFinished(1.0);

        $actual = $mutantProcess->getResultOutput();

        $this->assertSame($expected, $actual);
    }
}
