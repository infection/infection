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

namespace Infection\Process\Factory;

use Composer\XdebugHandler\XdebugHandler;
use function extension_loaded;
use Infection\AbstractTestFramework\TestFrameworkAdapter;
use Infection\Process\OriginalPhpProcess;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use const PHP_SAPI;
use Symfony\Component\Process\Process;

/**
 * @internal
 * @final
 */
class InitialTestsRunProcessFactory
{
    /**
     * Creates process with enabled debugger as test framework is going to use in the code coverage.
     *
     * @param string[] $phpExtraOptions
     */
    public function createProcess(
        TestFrameworkAdapter $testFrameworkAdapter,
        string $testFrameworkExtraOptions,
        array $phpExtraOptions,
        bool $skipCoverage,
    ): Process {
        // If we're expecting to receive a code coverage, test process must run in a vanilla environment
        $processClass = $skipCoverage ? Process::class : OriginalPhpProcess::class;

        return new $processClass(
            command: $testFrameworkAdapter->getInitialTestRunCommandLine(
                $testFrameworkExtraOptions,
                $phpExtraOptions,
                $skipCoverage,
            ),
            env: self::createEnvironment($skipCoverage),
            timeout: null, // Ignore the default timeout of 60 seconds
        );
    }

    /**
     * @return array<string, string>
     */
    private static function createEnvironment(bool $skipCoverage): array
    {
        $env = ['SHELL_VERBOSITY' => ShellCommandRunner::DEFAULT_SHELL_VERBOSITY];

        if (
            !$skipCoverage
            && self::shouldEnableXdebugCoverage()
        ) {
            $env['XDEBUG_MODE'] = 'coverage';
        }

        // InitialTestsRunProcessFactoryTest::test_it_creates_a_process_with_coverage catches
        // the loss of XDEBUG_MODE only when the runtime selects Xdebug for coverage.
        // @infection-ignore ArrayOneItem
        return $env;
    }

    private static function shouldEnableXdebugCoverage(): bool
    {
        // Prefer PCOV or phpdbg when either is available for coverage.
        //
        // InitialTestsRunProcessFactoryTest::test_it_creates_a_process_with_coverage covers this mutant
        // when CLI PHP loads both PCOV and Xdebug. We can't rely on that combination in every run.
        // @infection-ignore LogicalOr
        if (extension_loaded('pcov') || PHP_SAPI === 'phpdbg') {
            return false;
        }

        // Xdebug can be loaded in a mode such as develop or off.
        if (extension_loaded('xdebug')) {
            return true;
        }

        // Composer records the Xdebug version it unloaded so we can enable coverage
        // when the child restores the original PHP configuration.
        // Users who load Xdebug only through the initial test PHP options can set
        // XDEBUG_MODE=coverage explicitly.
        return XdebugHandler::getSkippedVersion() !== '';
    }
}
