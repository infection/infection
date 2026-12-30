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

namespace Infection\Tests\TestFramework\Psalm\Adapter;

use Infection\TestFramework\Common\CommandLineBuilder;
use Infection\TestFramework\Common\Process\DryRunAwareProcessFactory;
use Infection\TestFramework\Common\VersionParser;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use Infection\TestFramework\Psalm\Adapter\PsalmAdapter;
use Infection\TestFramework\Psalm\Process\PsalmMutantProcessFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(PsalmAdapter::class)]
final class PsalmAdapterTest extends TestCase
{
    public function test_it_has_a_name(): void
    {
        $adapter = $this->createAdapter($this->createStub(ShellCommandRunner::class));

        $this->assertSame('Psalm', $adapter->getName());
    }

    /**
     * @param list<string> $options
     * @param list<string> $expected
     */
    #[DataProvider('initialRunCommandLineProvider')]
    public function test_it_records_the_references_in_the_initial_run(array $options, array $expected): void
    {
        $adapter = $this->createAdapter($this->createStub(ShellCommandRunner::class), $options);

        $this->assertSame($expected, $adapter->getInitialRunCommandLine());
    }

    public static function initialRunCommandLineProvider(): iterable
    {
        yield 'no user option' => [
            [],
            [
                '/path/to/psalm',
                '--config=/path/to/psalm.xml',
                '--record-references',
                '--no-progress',
            ],
        ];

        yield 'user options' => [
            ['--memory-limit=4G', '--use-baseline=psalm-baseline.xml'],
            [
                '/path/to/psalm',
                '--config=/path/to/psalm.xml',
                '--record-references',
                '--no-progress',
                '--memory-limit=4G',
                '--use-baseline=psalm-baseline.xml',
            ],
        ];
    }

    public function test_it_retrieves_the_version_once(): void
    {
        $shellCommandRunner = $this->createMock(ShellCommandRunner::class);
        $shellCommandRunner
            ->expects($this->once())
            ->method('mustRun')
            ->with(['/path/to/psalm', '--version'])
            ->willReturn('Psalm 7.47.0@d5ba7fb')
        ;

        $adapter = $this->createAdapter($shellCommandRunner);

        $this->assertSame('7.47.0@d5ba7fb', $adapter->getVersion());
        $this->assertSame('7.47.0@d5ba7fb', $adapter->getVersion());
    }

    public function test_it_creates_mutant_process_creator(): void
    {
        $adapter = $this->createAdapter($this->createStub(ShellCommandRunner::class));

        $this->assertInstanceOf(
            PsalmMutantProcessFactory::class,
            $adapter->createMutantProcessFactory(),
        );
    }

    public function test_it_accepts_a_version_with_overlay_analysis(): void
    {
        $shellCommandRunner = $this->createMock(ShellCommandRunner::class);
        $shellCommandRunner
            ->expects($this->once())
            ->method('mustRun')
            ->with(['/path/to/psalm', '--help'])
            ->willReturn("Overlay analysis:\n    --overlay=ORIGINAL=REPLACEMENT\n")
        ;

        $this->createAdapter($shellCommandRunner)->assertMinimumVersionSatisfied();
    }

    public function test_it_rejects_a_version_without_overlay_analysis(): void
    {
        $shellCommandRunner = $this->createStub(ShellCommandRunner::class);
        $shellCommandRunner
            ->method('mustRun')
            ->willReturnMap([
                [['/path/to/psalm', '--help'], null, null, [], null, 60.0, null, "Options:\n    --diff\n"],
                [['/path/to/psalm', '--version'], null, null, [], null, 60.0, null, 'Psalm 7.47.0@d5ba7fb'],
            ])
        ;

        $adapter = $this->createAdapter($shellCommandRunner);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Infection requires Psalm 7.48 or newer, which has the "--overlay" option, but "7.47.0@d5ba7fb" is installed.',
        );

        $adapter->assertMinimumVersionSatisfied();
    }

    /**
     * @param list<string> $options
     */
    private function createAdapter(ShellCommandRunner $shellCommandRunner, array $options = []): PsalmAdapter
    {
        $commandLineBuilder = $this->createStub(CommandLineBuilder::class);
        $commandLineBuilder
            ->method('build')
            ->willReturnCallback(
                static fn (string $executable, array $phpExtraArgs, array $arguments): array => [
                    $executable,
                    ...$phpExtraArgs,
                    ...$arguments,
                ],
            )
        ;

        return new PsalmAdapter(
            new DryRunAwareProcessFactory(false),
            $this->createStub(MutantProcessDetectionStatusResolver::class),
            '/path/to/psalm.xml',
            '/path/to/psalm',
            $commandLineBuilder,
            new VersionParser(),
            31.0,
            $options,
            $shellCommandRunner,
        );
    }
}
