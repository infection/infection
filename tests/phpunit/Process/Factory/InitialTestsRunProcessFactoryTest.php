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

use Composer\XdebugHandler\XdebugHandler;
use function extension_loaded;
use Infection\AbstractTestFramework\TestFrameworkAdapter;
use Infection\Process\Factory\InitialTestsRunProcessFactory;
use Infection\Process\OriginalPhpProcess;
use Override;
use const PHP_SAPI;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(InitialTestsRunProcessFactory::class)]
final class InitialTestsRunProcessFactoryTest extends TestCase
{
    private MockObject&TestFrameworkAdapter $testFrameworkAdapterMock;

    private InitialTestsRunProcessFactory $factory;

    #[Override]
    protected function setUp(): void
    {
        $this->testFrameworkAdapterMock = $this->createMock(TestFrameworkAdapter::class);

        $this->factory = new InitialTestsRunProcessFactory();
    }

    public function test_it_creates_a_process_with_coverage_skipped(): void
    {
        $testFrameworkExtraOptions = '--stop-on-failure';
        $phpExtraOptions = ['-d memory_limit=-1'];

        $this->testFrameworkAdapterMock
            ->method('getInitialTestRunCommandLine')
            ->with($testFrameworkExtraOptions, $phpExtraOptions, true)
            ->willReturn(['/usr/bin/php'])
        ;

        $process = $this->factory->createProcess(
            $this->testFrameworkAdapterMock,
            $testFrameworkExtraOptions,
            $phpExtraOptions,
            true,
        );

        $this->assertContains($process->getCommandLine(), [
            "'/usr/bin/php'",
            // Windows variants
            '"/usr/bin/php"',
            '/usr/bin/php',
        ]);

        $this->assertNull($process->getTimeout());
        $this->assertSame(['SHELL_VERBOSITY' => '0'], $process->getEnv());
        $this->assertNotInstanceOf(OriginalPhpProcess::class, $process);
    }

    public function test_it_creates_a_process_with_coverage(): void
    {
        $testFrameworkExtraOptions = '--stop-on-failure';
        $phpExtraOptions = ['-d memory_limit=-1'];

        $this->testFrameworkAdapterMock
            ->method('getInitialTestRunCommandLine')
            ->with($testFrameworkExtraOptions, $phpExtraOptions, false)
            ->willReturn(['/usr/bin/php'])
        ;

        $expectedEnv = !extension_loaded('pcov')
            && PHP_SAPI !== 'phpdbg'
            && (extension_loaded('xdebug') || XdebugHandler::getSkippedVersion() !== '')
                ? ['SHELL_VERBOSITY' => '0', 'XDEBUG_MODE' => 'coverage']
                : ['SHELL_VERBOSITY' => '0'];

        $process = $this->factory->createProcess(
            $this->testFrameworkAdapterMock,
            $testFrameworkExtraOptions,
            $phpExtraOptions,
            false,
        );

        $this->assertContains($process->getCommandLine(), [
            "'/usr/bin/php'",
            // Windows variants
            '"/usr/bin/php"',
            '/usr/bin/php',
        ]);
        $this->assertNull($process->getTimeout());
        $this->assertSame($expectedEnv, $process->getEnv());
        $this->assertInstanceOf(OriginalPhpProcess::class, $process);
    }
}
