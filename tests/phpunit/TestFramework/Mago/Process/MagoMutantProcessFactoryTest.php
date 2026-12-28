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

namespace Infection\Tests\TestFramework\Mago\Process;

use Infection\AbstractTestFramework\Coverage\TestLocation;
use Infection\Mutant\DetectionStatus;
use Infection\Mutation\Mutation;
use Infection\Mutator\Loop\For_;
use Infection\PhpParser\MutatedNode;
use Infection\Process\DryRunProcess;
use Infection\TestFramework\Common\CommandLineBuilder;
use Infection\TestFramework\Common\Process\DryRunAwareProcessFactory;
use Infection\TestFramework\Common\Process\ProcessFactory;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use Infection\TestFramework\Mago\Process\MagoMutantProcessFactory;
use Infection\Testing\MutatorName;
use Infection\Testing\TestFramework\Debug\FixedMutantProcessDetectionStatusResolver;
use Infection\Tests\Mutant\MutantBuilder;
use Infection\Tests\TestingUtility\Mutant\InspectsMutantProcess;
use PhpParser\Node;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

#[CoversClass(MagoMutantProcessFactory::class)]
final class MagoMutantProcessFactoryTest extends TestCase
{
    use InspectsMutantProcess;

    #[DataProvider('processModeProvider')]
    public function test_it_creates_a_process_with_timeout(bool $dryRun, string $expectedProcessClass): void
    {
        $mutant = MutantBuilder::withMinimalTestData()
            ->withMutantFilePath($mutantFilePath = '/path/to/mutant')
            ->withMutation(new Mutation(
                $originalFilePath = 'path/to/Foo.php',
                [],
                For_::class,
                MutatorName::getName(For_::class),
                [
                    'startLine' => 10,
                    'endLine' => 15,
                    'startTokenPos' => 0,
                    'endTokenPos' => 8,
                    'startFilePos' => 2,
                    'endFilePos' => 4,
                ],
                'Unknown',
                MutatedNode::wrap(new Node\Stmt\Nop()),
                0,
                [
                    new TestLocation(
                        'FooTest::test_it_can_instantiate',
                        '/path/to/acme/FooTest.php',
                        0.01,
                    ),
                ],
                [],
                '',
            ))
            ->withMutatedCode('killed#0')
            ->withDiff(<<<'DIFF'
                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'killed#0';

                DIFF)
            ->withPrettyPrintedOriginalCode('<?php $a = 1;')
            ->build()
        ;

        $detectionStatusResolver = $this->createStub(MutantProcessDetectionStatusResolver::class);
        $commandLineBuilder = $this->createMock(CommandLineBuilder::class);
        $commandLineBuilder
            ->expects($this->once())
            ->method('build')
            ->with('/path/to/mago', [], [
                '--colors=never',
                '--threads=1',
                'analyze',
                '--reporting-format=short',
                '--substitute',
                "{$originalFilePath}={$mutantFilePath}",
            ])
            ->willReturn(['/path/to/mago'])
        ;
        $expectedCommandLine = (new Process(['/path/to/mago']))->getCommandLine();

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects($this->never())
            ->method('dumpFile')
        ;

        $factory = new MagoMutantProcessFactory(
            new DryRunAwareProcessFactory($dryRun),
            $detectionStatusResolver,
            '/path/to/mago',
            $commandLineBuilder,
            100.0,
            [],
        );

        $mutantProcess = $factory->create($mutant);

        $process = self::getConfiguredProcess($mutantProcess);

        $this->assertSame(100.0, $process->getTimeout());
        $this->assertSame(['SHELL_VERBOSITY' => '0'], $process->getEnv());
        $this->assertSame($expectedProcessClass, $process::class);
        $this->assertSame($expectedCommandLine, $process->getCommandLine());

        $this->assertFalse($mutantProcess->isTimedOut());
    }

    public static function processModeProvider(): iterable
    {
        yield 'ordinary process' => [false, Process::class];

        yield 'dry-run process' => [true, DryRunProcess::class];
    }

    public function test_it_creates_a_process_with_multiple_options(): void
    {
        $mutant = MutantBuilder::withMinimalTestData()
            ->withMutantFilePath($mutantFilePath = '/path/to/mutant')
            ->withMutation(new Mutation(
                $originalFilePath = 'path/to/Foo.php',
                [],
                For_::class,
                MutatorName::getName(For_::class),
                [
                    'startLine' => 10,
                    'endLine' => 15,
                    'startTokenPos' => 0,
                    'endTokenPos' => 8,
                    'startFilePos' => 2,
                    'endFilePos' => 4,
                ],
                'Unknown',
                MutatedNode::wrap(new Node\Stmt\Nop()),
                0,
                [
                    new TestLocation(
                        'FooTest::test_it_can_instantiate',
                        '/path/to/acme/FooTest.php',
                        0.01,
                    ),
                ],
                [],
                '',
            ))
            ->withMutatedCode('killed#0')
            ->withDiff(<<<'DIFF'
                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'killed#0';

                DIFF)
            ->withPrettyPrintedOriginalCode('<?php $a = 1;')
            ->build()
        ;

        $detectionStatusResolver = $this->createStub(MutantProcessDetectionStatusResolver::class);
        $commandLineBuilder = $this->createMock(CommandLineBuilder::class);
        $commandLineBuilder
            ->expects($this->once())
            ->method('build')
            ->with('/path/to/mago', [], [
                '--colors=never',
                '--threads=1',
                'analyze',
                '--reporting-format=short',
                '--substitute',
                "{$originalFilePath}={$mutantFilePath}",
                '--no-stubs',
                '--baseline /path/to/baseline.toml',
            ])
            ->willReturn(['/path/to/mago'])
        ;

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects($this->never())
            ->method('dumpFile')
        ;

        $factory = new MagoMutantProcessFactory(
            new DryRunAwareProcessFactory(isDryRun: false),
            $detectionStatusResolver,
            '/path/to/mago',
            $commandLineBuilder,
            100.0,
            [
                '--no-stubs',
                '--baseline /path/to/baseline.toml',
            ],
        );

        $mutantProcess = $factory->create($mutant);

        $process = self::getConfiguredProcess($mutantProcess);

        $this->assertSame(100.0, $process->getTimeout());
        $this->assertFalse($process->isStarted());

        $this->assertFalse($mutantProcess->isTimedOut());
    }

    public function test_it_creates_a_process_without_options(): void
    {
        $mutant = MutantBuilder::withMinimalTestData()
            ->withMutantFilePath($mutantFilePath = '/path/to/mutant')
            ->withMutation(new Mutation(
                $originalFilePath = 'path/to/Foo.php',
                [],
                For_::class,
                MutatorName::getName(For_::class),
                [
                    'startLine' => 10,
                    'endLine' => 15,
                    'startTokenPos' => 0,
                    'endTokenPos' => 8,
                    'startFilePos' => 2,
                    'endFilePos' => 4,
                ],
                'Unknown',
                MutatedNode::wrap(new Node\Stmt\Nop()),
                0,
                [
                    new TestLocation(
                        'FooTest::test_it_can_instantiate',
                        '/path/to/acme/FooTest.php',
                        0.01,
                    ),
                ],
                [],
                '',
            ))
            ->withMutatedCode('killed#0')
            ->withDiff(<<<'DIFF'
                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'killed#0';

                DIFF)
            ->withPrettyPrintedOriginalCode('<?php $a = 1;')
            ->build()
        ;

        $detectionStatusResolver = $this->createStub(MutantProcessDetectionStatusResolver::class);
        $commandLineBuilder = $this->createMock(CommandLineBuilder::class);
        $commandLineBuilder
            ->expects($this->once())
            ->method('build')
            ->with('/path/to/mago', [], [
                '--colors=never',
                '--threads=1',
                'analyze',
                '--reporting-format=short',
                '--substitute',
                "{$originalFilePath}={$mutantFilePath}",
            ])
            ->willReturn(['/path/to/mago'])
        ;

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects($this->never())
            ->method('dumpFile')
        ;

        $factory = new MagoMutantProcessFactory(
            new DryRunAwareProcessFactory(isDryRun: false),
            $detectionStatusResolver,
            '/path/to/mago',
            $commandLineBuilder,
            100.0,
            [],
        );

        $mutantProcess = $factory->create($mutant);

        $process = self::getConfiguredProcess($mutantProcess);

        $this->assertSame(100.0, $process->getTimeout());
        $this->assertFalse($process->isStarted());

        $this->assertFalse($mutantProcess->isTimedOut());
    }

    public function test_it_includes_standard_error_in_the_result_output(): void
    {
        $expected = "analysis output\n\ndiagnostic";

        $process = $this->createConfiguredStub(
            Process::class,
            [
                'getOutput' => 'analysis output',
                'getErrorOutput' => 'diagnostic',
            ],
        );

        $processFactory = $this->createStub(ProcessFactory::class);
        $processFactory
            ->method('create')
            ->willReturn($process)
        ;

        $factory = new MagoMutantProcessFactory(
            $processFactory,
            new FixedMutantProcessDetectionStatusResolver(DetectionStatus::ESCAPED),
            '/path/to/mago',
            $this->createStub(CommandLineBuilder::class),
            100.0,
            [],
        );

        $mutantProcess = $factory->create(MutantBuilder::withMinimalTestData()->build());

        $mutantProcess->markAsFinished(1.0);
        $actual = $mutantProcess->getResultOutput();

        $this->assertSame($expected, $actual);
    }
}
