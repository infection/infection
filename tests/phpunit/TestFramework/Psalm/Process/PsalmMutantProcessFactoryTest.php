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

namespace Infection\Tests\TestFramework\Psalm\Process;

use Infection\Process\DryRunProcess;
use Infection\TestFramework\Common\CommandLineBuilder;
use Infection\TestFramework\Common\Process\DryRunAwareProcessFactory;
use Infection\TestFramework\Common\Process\ProcessFactory;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use Infection\TestFramework\Psalm\Process\PsalmMutantProcessFactory;
use Infection\Tests\Mutant\MutantBuilder;
use Infection\Tests\Mutation\MutationBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

#[CoversClass(PsalmMutantProcessFactory::class)]
final class PsalmMutantProcessFactoryTest extends TestCase
{
    /**
     * @param list<string> $options
     * @param list<string> $expectedArguments
     */
    #[DataProvider('commandLineProvider')]
    public function test_it_creates_a_process_with_timeout(
        float $timeout,
        array $options,
        bool $dryRun,
        float $expectedTimeout,
        string $expectedProcessClass,
        array $expectedArguments,
    ): void {
        $mutant = MutantBuilder::withMinimalTestData()
            ->withMutantFilePath('/path/to/mutant')
            ->build()
        ;
        $originalFilePath = $mutant->getMutation()->getOriginalFilePath();

        $commandLineBuilder = $this->createMock(CommandLineBuilder::class);
        $commandLineBuilder
            ->expects($this->once())
            ->method('build')
            ->with('/path/to/psalm', [], [
                '--config=/path/to/psalm.xml',
                "--overlay={$originalFilePath}=/path/to/mutant",
                ...$expectedArguments,
            ])
            ->willReturn(['/path/to/psalm'])
        ;

        $factory = new PsalmMutantProcessFactory(
            new DryRunAwareProcessFactory($dryRun),
            $this->createStub(MutantProcessDetectionStatusResolver::class),
            '/path/to/psalm.xml',
            '/path/to/psalm',
            $commandLineBuilder,
            $timeout,
            $options,
        );

        $mutantProcess = $factory->create($mutant);

        $process = $mutantProcess->getProcess();

        $this->assertSame($expectedTimeout, $process->getTimeout());
        $this->assertSame(['SHELL_VERBOSITY' => '0'], $process->getEnv());
        $this->assertSame($expectedProcessClass, $process::class);
        $this->assertSame((new Process(['/path/to/psalm']))->getCommandLine(), $process->getCommandLine());

        $this->assertSame($mutant, $mutantProcess->getMutant());
        $this->assertSame('Psalm', $mutantProcess->getTestFrameworkName());
        $this->assertFalse($mutantProcess->isTimedOut());
    }

    public static function commandLineProvider(): iterable
    {
        yield 'ordinary process' => [
            10.0,
            [],
            false,
            10.0,
            Process::class,
            ['--overlay-timeout=8', '--output-format=json', '--no-progress', '--threads=1'],
        ];

        yield 'dry-run process' => [
            10.0,
            [],
            true,
            10.0,
            DryRunProcess::class,
            ['--overlay-timeout=8', '--output-format=json', '--no-progress', '--threads=1'],
        ];

        yield 'fractional timeout' => [
            4.5,
            [],
            false,
            4.5,
            Process::class,
            ['--overlay-timeout=2.5', '--output-format=json', '--no-progress', '--threads=1'],
        ];

        yield 'timeout shorter than the margin' => [
            1.0,
            [],
            false,
            1.0,
            Process::class,
            ['--overlay-timeout=0.5', '--output-format=json', '--no-progress', '--threads=1'],
        ];

        yield 'threads of the user' => [
            10.0,
            ['--memory-limit=4G', '--threads=4'],
            false,
            10.0,
            Process::class,
            [
                '--overlay-timeout=8',
                '--output-format=json',
                '--no-progress',
                '--memory-limit=4G',
                '--threads=4',
            ],
        ];

        yield 'multiple options' => [
            10.0,
            ['--memory-limit=4G', '--use-baseline=psalm-baseline.xml'],
            false,
            10.0,
            Process::class,
            [
                '--overlay-timeout=8',
                '--output-format=json',
                '--no-progress',
                '--threads=1',
                '--memory-limit=4G',
                '--use-baseline=psalm-baseline.xml',
            ],
        ];
    }

    public function test_it_sends_an_original_path_with_an_equals_sign_as_input(): void
    {
        $mutant = MutantBuilder::withMinimalTestData()
            ->withMutantFilePath('/path/to/mutant')
            ->withMutation(
                MutationBuilder::withMinimalTestData()
                    ->withOriginalFilePath('/path/a=b/Foo.php')
                    ->build(),
            )
            ->build()
        ;

        $commandLineBuilder = $this->createMock(CommandLineBuilder::class);
        $commandLineBuilder
            ->expects($this->once())
            ->method('build')
            ->with('/path/to/psalm', [], [
                '--config=/path/to/psalm.xml',
                '--overlays-from=-',
                '--overlay-timeout=8',
                '--output-format=json',
                '--no-progress',
                '--threads=1',
            ])
            ->willReturn(['/path/to/psalm'])
        ;

        $factory = new PsalmMutantProcessFactory(
            new DryRunAwareProcessFactory(false),
            $this->createStub(MutantProcessDetectionStatusResolver::class),
            '/path/to/psalm.xml',
            '/path/to/psalm',
            $commandLineBuilder,
            10.0,
            [],
        );

        $process = $factory->create($mutant)->getProcess();

        $this->assertSame(
            '{"overlays":[{"path":"\/path\/a=b\/Foo.php","replacement":"\/path\/to\/mutant"}]}',
            $process->getInput(),
        );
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

        $factory = new PsalmMutantProcessFactory(
            $processFactory,
            $this->createStub(MutantProcessDetectionStatusResolver::class),
            '/path/to/psalm.xml',
            '/path/to/psalm',
            $this->createStub(CommandLineBuilder::class),
            100.0,
            [],
        );

        $mutantProcess = $factory->create(MutantBuilder::withMinimalTestData()->build());

        $actual = $mutantProcess->getResultOutput();

        $this->assertSame($expected, $actual);
    }
}
