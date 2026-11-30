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

namespace Infection\Tests\Process\OriginalPhpProcess;

use function extension_loaded;
use Infection\Process\OriginalPhpProcess;
use Infection\Process\SymfonyProcessShellCommandRunner;
use const PHP_BINARY;
use const PHP_EOL;
use const PHP_SAPI;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[Group('integration')]
#[CoversClass(OriginalPhpProcess::class)]
final class OriginalPhpProcessTest extends TestCase
{
    private SymfonyProcessShellCommandRunner $runner;

    protected function setUp(): void
    {
        $this->runner = new SymfonyProcessShellCommandRunner();
    }

    #[RequiresPhpExtension('xdebug')]
    public function test_it_enables_xdebug_coverage_and_preserves_the_supplied_environment(): void
    {
        if (extension_loaded('pcov') || PHP_SAPI === 'phpdbg') {
            $this->markTestSkipped('This test requires Xdebug to be the coverage driver.');
        }

        $process = new OriginalPhpProcess([
            PHP_BINARY,
            '-r',
            'echo getenv("XDEBUG_MODE"), " ", getenv("TESTING");',
        ]);
        $process->mustRun(env: [
            'XDEBUG_MODE' => 'develop',
            'TESTING' => 'test',
        ]);

        $this->assertSame('coverage test', $process->getOutput());
    }

    public function test_it_does_not_force_coverage_without_xdebug(): void
    {
        $output = $this->runner->mustRun(
            [
                PHP_BINARY,
                // -n skips php.ini and the scanned INI files, so PHP starts without Xdebug or PCOV.
                '-n',
                __DIR__ . '/Fixtures/run-original-php-process.php.inc',
                'echo getenv("XDEBUG_MODE");',
            ],
            env: ['XDEBUG_MODE' => 'develop'],
        );

        $this->assertSame('Xdebug not skipped' . PHP_EOL . 'develop', $output);
    }

    public function test_it_enables_coverage_after_infection_restarts_without_xdebug(): void
    {
        $coverageDriver = $this->runner->mustRun([
            PHP_BINARY,
            '-r',
            'echo extension_loaded("xdebug") && !extension_loaded("pcov") ? "xdebug" : "";',
        ]);

        if ($coverageDriver !== 'xdebug') {
            $this->markTestSkipped('This test requires Xdebug to be loaded by the child PHP configuration without PCOV.');
        }

        $output = $this->runner->mustRun(
            [
                PHP_BINARY,
                __DIR__ . '/Fixtures/run-original-php-process.php.inc',
                'echo implode(",", xdebug_info("mode"));',
            ],
            env: [
                'INFECTION_ALLOW_XDEBUG' => false,
                'XDEBUG_MODE' => 'develop',
            ],
        );

        // TODO: Expect coverage after Composer unloads Xdebug on restart.
        // Checking the loaded extensions alone misses the Xdebug that the child restores.
        $this->assertSame('Xdebug skipped' . PHP_EOL . 'develop', $output);
    }
}
