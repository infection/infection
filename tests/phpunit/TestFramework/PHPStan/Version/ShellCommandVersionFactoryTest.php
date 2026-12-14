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

namespace Infection\Tests\TestFramework\PHPStan\Version;

use Infection\AbstractTestFramework\InvalidVersion;
use Infection\TestFramework\Common\CommandLineBuilder;
use Infection\TestFramework\Common\VersionParser;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use Infection\TestFramework\PHPStan\Version\ShellCommandVersionFactory;
use Infection\Tests\TestingUtility\PHPUnit\ExpectsThrowables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Exception\RuntimeException;

#[CoversClass(ShellCommandVersionFactory::class)]
final class ShellCommandVersionFactoryTest extends TestCase
{
    use ExpectsThrowables;

    public function test_it_detects_the_version_of_the_selected_executable(): void
    {
        $builder = $this->createMock(CommandLineBuilder::class);
        $builder
            ->expects($this->once())
            ->method('build')
            ->with('tools/phpstan', ['-d memory_limit=-1'], ['--version'])
            ->willReturn(['php', '-d memory_limit=-1', 'tools/phpstan', '--version'])
        ;
        $runner = $this->createMock(ShellCommandRunner::class);
        $runner
            ->expects($this->once())
            ->method('mustRun')
            ->with(['php', '-d memory_limit=-1', 'tools/phpstan', '--version'])
            ->willReturn('PHPStan 2.1.17')
        ;

        $factory = new ShellCommandVersionFactory(
            'tools/phpstan',
            ['-d memory_limit=-1'],
            $builder,
            $runner,
            new VersionParser(),
        );

        $this->assertSame('2.1.17', $factory->detect()->value);
    }

    public function test_it_preserves_the_command_failure(): void
    {
        $failure = new RuntimeException('Command failed');
        $runner = $this->createStub(ShellCommandRunner::class);
        $runner->method('mustRun')->willThrowException($failure);
        $factory = new ShellCommandVersionFactory(
            'tools/phpstan',
            [],
            $this->createStub(CommandLineBuilder::class),
            $runner,
            new VersionParser(),
        );

        $exception = $this->expectToThrow($factory->detect(...));

        $this->assertInstanceOf(InvalidVersion::class, $exception);
        $this->assertSame(
            'Could not detect the PHPStan version from "tools/phpstan". Command failed',
            $exception->getMessage(),
        );
        $this->assertSame($failure, $exception->getPrevious());
    }

    public function test_it_rejects_output_without_a_version(): void
    {
        $runner = $this->createStub(ShellCommandRunner::class);
        $runner->method('mustRun')->willReturn('PHPStan unknown');
        $factory = new ShellCommandVersionFactory(
            'tools/phpstan',
            [],
            $this->createStub(CommandLineBuilder::class),
            $runner,
            new VersionParser(),
        );

        $this->expectException(InvalidVersion::class);
        $this->expectExceptionMessage('PHPStan unknown');

        $factory->detect();
    }
}
