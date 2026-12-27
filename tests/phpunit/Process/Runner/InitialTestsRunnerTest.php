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

namespace Infection\Tests\Process\Runner;

use Closure;
use Composer\XdebugHandler\XdebugHandler;
use function extension_loaded;
use Infection\AbstractTestFramework\InvalidVersion;
use Infection\AbstractTestFramework\TestFrameworkAdapter;
use Infection\Framework\OperatingSystem;
use Infection\Process\Runner\InitialTestsRunner;
use Infection\TestFramework\Contracts\CompletedProcess;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use Infection\TestFramework\Contracts\TestFrameworkLogger;
use Infection\Tests\TestFramework\Contracts\CompletedProcessBuilder;
use const PHP_SAPI;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

#[CoversClass(InitialTestsRunner::class)]
final class InitialTestsRunnerTest extends TestCase
{
    #[DataProvider('initialRunProvider')]
    public function test_it_runs_the_command_and_reports_progress(
        ?string $version,
        string $expectedVersion,
        bool $skipCoverage,
        int $exitCode,
    ): void {
        $shellCommandRunner = $this->createMock(ShellCommandRunner::class);
        $runner = new InitialTestsRunner($shellCommandRunner);
        $testFrameworkAdapter = $this->createMock(TestFrameworkAdapter::class);

        $testFrameworkAdapter
            ->expects($this->once())
            ->method('getName')
            ->willReturn('PHPUnit')
        ;

        $versionExpectation = $testFrameworkAdapter
            ->expects($this->once())
            ->method('getVersion');

        if ($version === null) {
            $versionExpectation->willThrowException(new InvalidVersion('Invalid version output.'));
        } else {
            $versionExpectation->willReturn($version);
        }

        $testFrameworkExtraOptions = '--stop-on-failure';
        $phpExtraOptions = ['-d', 'memory_limit=-1'];
        $command = ['./php', '-d', 'memory_limit=-1', 'phpunit', '--configuration=some config.xml'];
        $commandLine = OperatingSystem::isWindows()
            ? './php -d "memory_limit=-1" phpunit "--configuration=some config.xml"'
            : "'./php' '-d' 'memory_limit=-1' 'phpunit' '--configuration=some config.xml'";

        $expected = CompletedProcessBuilder::withMinimalTestData()
            ->withCommand($command)
            ->withExitCode($exitCode)
            ->withStdout('pingpong')
            ->withStderr('warning')
            ->build()
        ;

        $testFrameworkAdapter
            ->expects($this->once())
            ->method('getInitialTestRunCommandLine')
            ->with($testFrameworkExtraOptions, $phpExtraOptions, $skipCoverage)
            ->willReturn($command)
        ;

        $expectedEnv = $skipCoverage
            || extension_loaded('pcov')
            || PHP_SAPI === 'phpdbg'
            || (!extension_loaded('xdebug') && XdebugHandler::getSkippedVersion() === '')
            ? []
            : ['XDEBUG_MODE' => 'coverage'];

        $logger = $this->createMock(TestFrameworkLogger::class);
        $logger
            ->expects($this->once())
            ->id('started')
            ->method('initialRunStarted')
            ->with('PHPUnit', $expectedVersion, $commandLine)
        ;
        $logger
            ->expects($this->exactly(3))
            ->after('started')
            ->id('progressed')
            ->method('initialRunProgressed')
            ->with('PHPUnit')
        ;
        $logger
            ->expects($this->once())
            ->after('progressed')
            ->method('initialRunFinished')
            ->with('PHPUnit', 'pingpong')
        ;

        $shellCommandRunner
            ->expects($this->once())
            ->method('run')
            ->with($command, $this->isInstanceOf(Closure::class), null, $expectedEnv, null, null, null, !$skipCoverage)
            ->willReturnCallback(static function (array $_command, Closure $callback) use ($expected): CompletedProcess {
                $callback(Process::OUT, 'ping');
                $callback(Process::ERR, 'warning');
                $callback(Process::OUT, 'pong');

                return $expected;
            })
        ;

        $actual = $runner->run(
            $testFrameworkAdapter,
            $testFrameworkExtraOptions,
            $phpExtraOptions,
            $skipCoverage,
            $logger,
        );

        $this->assertSame($expected, $actual);
    }

    public function test_it_formats_the_command_line_for_the_test_framework_adapter(): void
    {
        $command = ['./phpunit', '--configuration=some config.xml'];
        $expected = OperatingSystem::isWindows()
            ? './phpunit "--configuration=some config.xml"'
            : "'./phpunit' '--configuration=some config.xml'";

        $runner = new InitialTestsRunner($this->createStub(ShellCommandRunner::class));

        $actual = $runner->formatCommandLine($command);

        $this->assertSame($expected, $actual);
    }

    public static function initialRunProvider(): iterable
    {
        yield 'coverage with a known version' => ['6.5.4', '6.5.4', false, 0];

        yield 'coverage with an unknown version' => [null, 'unknown', false, 0];

        yield 'coverage skipped' => ['6.5.4', '6.5.4', true, 0];

        yield 'unsuccessful command' => ['6.5.4', '6.5.4', false, 3];
    }
}
