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

namespace Infection\Tests\TestFramework\PHPStan\Adapter;

use Infection\TestFramework\Common\CommandLineBuilder;
use Infection\TestFramework\Common\Process\DryRunAwareProcessFactory;
use Infection\TestFramework\Common\Version\VersionFactory;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use Infection\TestFramework\PHPStan\Adapter\PHPStanAdapter;
use Infection\TestFramework\PHPStan\Process\PHPStanMutantProcessFactory;
use Infection\TestFramework\PHPStan\Version\Version;
use Override;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;

#[AllowMockObjectsWithoutExpectations]
#[CoversClass(PHPStanAdapter::class)]
final class PHPStanAdapterTest extends TestCase
{
    private PHPStanAdapter $adapter;

    private CommandLineBuilder&MockObject $commandLineBuilder;

    /**
     * @var VersionFactory<Version>&MockObject
     */
    private VersionFactory&MockObject $versionFactory;

    #[Override]
    protected function setUp(): void
    {
        $this->commandLineBuilder = $this->createMock(CommandLineBuilder::class);
        /** @var VersionFactory<Version>&MockObject $versionFactory */
        $versionFactory = $this->createMock(VersionFactory::class);
        $this->versionFactory = $versionFactory;

        $this->adapter = new PHPStanAdapter(
            new DryRunAwareProcessFactory(false),
            $this->createStub(Filesystem::class),
            $this->createStub(MutantProcessDetectionStatusResolver::class),
            '/path/to/phpstan-config-path',
            '/path/to/phpstan',
            $this->commandLineBuilder,
            $this->versionFactory,
            31.0,
            '/tmp',
            [],
        );
    }

    public function test_it_has_a_name(): void
    {
        $this->assertSame('PHPStan', $this->adapter->getName());
    }

    public function test_it_builds_initial_run_command_line(): void
    {
        $this->commandLineBuilder
            ->expects($this->once())
            ->method('build')
            ->with('/path/to/phpstan', ['-d memory_limit=-1'], ['--configuration=/path/to/phpstan-config-path'])
            ->willReturn(['/usr/bin/php', '/path/to/phpstan', '--configuration=/path/to/phpstan-config-path'])
        ;

        $this->assertSame([
            '/usr/bin/php',
            '/path/to/phpstan',
            '--configuration=/path/to/phpstan-config-path',
        ], $this->adapter->getInitialRunCommandLine());
    }

    public function test_it_builds_initial_run_command_line_with_single_option(): void
    {
        $adapter = new PHPStanAdapter(
            new DryRunAwareProcessFactory(false),
            $this->createStub(Filesystem::class),
            $this->createStub(MutantProcessDetectionStatusResolver::class),
            '/path/to/phpstan-config-path',
            '/path/to/phpstan',
            $this->commandLineBuilder,
            $this->versionFactory,
            31.0,
            '/tmp',
            ['--memory-limit=1G'],
        );

        $this->commandLineBuilder
            ->expects($this->once())
            ->method('build')
            ->with('/path/to/phpstan', ['-d memory_limit=-1'], [
                '--configuration=/path/to/phpstan-config-path',
                '--memory-limit=1G',
            ])
            ->willReturn(['/usr/bin/php', '/path/to/phpstan', '--configuration=/path/to/phpstan-config-path', '--memory-limit=1G'])
        ;

        $this->assertSame([
            '/usr/bin/php',
            '/path/to/phpstan',
            '--configuration=/path/to/phpstan-config-path',
            '--memory-limit=1G',
        ], $adapter->getInitialRunCommandLine());
    }

    public function test_it_builds_initial_run_command_line_with_multiple_options(): void
    {
        $adapter = new PHPStanAdapter(
            new DryRunAwareProcessFactory(false),
            $this->createStub(Filesystem::class),
            $this->createStub(MutantProcessDetectionStatusResolver::class),
            '/path/to/phpstan-config-path',
            '/path/to/phpstan',
            $this->commandLineBuilder,
            $this->versionFactory,
            31.0,
            '/tmp',
            ['--memory-limit=-1', '--no-progress'],
        );

        $this->commandLineBuilder
            ->expects($this->once())
            ->method('build')
            ->with('/path/to/phpstan', ['-d memory_limit=-1'], [
                '--configuration=/path/to/phpstan-config-path',
                '--memory-limit=-1',
                '--no-progress',
            ])
            ->willReturn(['/usr/bin/php', '/path/to/phpstan', '--configuration=/path/to/phpstan-config-path', '--memory-limit=-1', '--no-progress'])
        ;

        $this->assertSame([
            '/usr/bin/php',
            '/path/to/phpstan',
            '--configuration=/path/to/phpstan-config-path',
            '--memory-limit=-1',
            '--no-progress',
        ], $adapter->getInitialRunCommandLine());
    }

    public function test_it_builds_initial_run_command_line_with_complex_options(): void
    {
        $adapter = new PHPStanAdapter(
            new DryRunAwareProcessFactory(false),
            $this->createStub(Filesystem::class),
            $this->createStub(MutantProcessDetectionStatusResolver::class),
            '/path/to/phpstan-config-path',
            '/path/to/phpstan',
            $this->commandLineBuilder,
            $this->versionFactory,
            31.0,
            '/tmp',
            ['--memory-limit=2G', '--level=max', '--no-progress'],
        );

        $this->commandLineBuilder
            ->expects($this->once())
            ->method('build')
            ->with('/path/to/phpstan', ['-d memory_limit=-1'], [
                '--configuration=/path/to/phpstan-config-path',
                '--memory-limit=2G',
                '--level=max',
                '--no-progress',
            ])
            ->willReturn(['/usr/bin/php', '/path/to/phpstan', '--configuration=/path/to/phpstan-config-path', '--memory-limit=2G', '--level=max', '--no-progress'])
        ;

        $this->assertSame([
            '/usr/bin/php',
            '/path/to/phpstan',
            '--configuration=/path/to/phpstan-config-path',
            '--memory-limit=2G',
            '--level=max',
            '--no-progress',
        ], $adapter->getInitialRunCommandLine());
    }

    public function test_it_reuses_the_detected_version_for_the_minimum_version_check(): void
    {
        $this->versionFactory
            ->expects($this->once())
            ->method('detect')
            ->willReturn(new Version('9.0'))
        ;

        $this->assertSame('9.0', $this->adapter->getVersion());
        $this->adapter->assertMinimumVersionSatisfied();
    }

    public function test_it_rejects_an_unsupported_version(): void
    {
        $this->versionFactory
            ->expects($this->once())
            ->method('detect')
            ->willReturn(new Version('0.12.0'))
        ;

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Infection requires PHPStan version >=1.12.27 or >=2.1.17, but "0.12.0" is installed.');

        $this->adapter->assertMinimumVersionSatisfied();
    }

    public function test_it_creates_mutant_process_creator(): void
    {
        $this->assertInstanceOf(
            PHPStanMutantProcessFactory::class,
            $this->adapter->createMutantProcessFactory(),
        );
    }
}
