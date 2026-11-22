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

use Infection\AbstractTestFramework\InvalidVersion;
use Infection\AbstractTestFramework\TestFrameworkAdapter;
use Infection\Process\Factory\InitialTestsRunProcessFactory;
use Infection\Process\Runner\InitialTestsRunner;
use Infection\TestFramework\Contracts\TestFrameworkLogger;
use Infection\Tests\TestingUtility\Process\TestPhpExecutableFinder;
use const PHP_SAPI;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

#[CoversClass(InitialTestsRunner::class)]
final class InitialTestsRunnerTest extends TestCase
{
    #[DataProvider('versionProvider')]
    public function test_it_reports_the_initial_run_to_the_logger(?string $version, string $expectedVersion): void
    {
        $adapter = $this->createStub(TestFrameworkAdapter::class);
        $adapter
            ->method('getName')
            ->willReturn('PHPUnit')
        ;
        $versionExpectation = $adapter->method('getVersion');

        if ($version === null) {
            $versionExpectation->willThrowException(new InvalidVersion('Invalid version output.'));
        } else {
            $versionExpectation->willReturn($version);
        }

        $process = $this->createMock(Process::class);
        $process
            ->method('getCommandLine')
            ->willReturn('phpunit --stop-on-failure')
        ;
        $process
            ->method('getOutput')
            ->willReturn('pingpong')
        ;
        $process
            ->expects($this->once())
            ->method('run')
            ->willReturnCallback(static function (callable $callback): int {
                $callback(Process::OUT, 'ping');
                $callback(Process::OUT, 'pong');

                return 0;
            })
        ;

        $logger = $this->createMock(TestFrameworkLogger::class);
        $logger
            ->expects($this->once())
            ->id('started')
            ->method('initialRunStarted')
            ->with('PHPUnit', $expectedVersion, 'phpunit --stop-on-failure')
        ;
        $logger
            ->expects($this->exactly(2))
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

        $this->assertSame(
            $process,
            $this->runInitialTests($adapter, $process, $logger),
        );
    }

    #[DataProvider('exitCodeProvider')]
    public function test_it_continues_after_stderr_output_and_preserves_the_exit_code(int $exitCode): void
    {
        if (PHP_SAPI === 'phpdbg') {
            $this->markTestSkipped('The process runs differently under PHPDBG.');
        }

        $adapter = $this->createStub(TestFrameworkAdapter::class);
        $adapter
            ->method('getName')
            ->willReturn('PHPUnit')
        ;

        // Wait for the progress notification before continuing after stderr output.
        $code = <<<PHP
            fwrite(STDERR, 'diagnostic');
            fgets(STDIN);
            echo 'continued';
            exit({$exitCode});
            PHP;
        $input = new InputStream();
        $process = new Process([TestPhpExecutableFinder::find(), '-r', $code]);
        $process->setInput($input);
        $process->setTimeout(2.0);

        $logger = $this->createMock(TestFrameworkLogger::class);
        $logger
            ->expects($this->atLeastOnce())
            ->method('initialRunProgressed')
            ->with('PHPUnit')
            ->willReturnCallback(static function () use ($input): void {
                if (!$input->isClosed()) {
                    $input->write("continue\n");
                    $input->close();
                }
            })
        ;
        $logger
            ->expects($this->once())
            ->method('initialRunFinished')
            ->with('PHPUnit', 'continued')
        ;

        $actual = $this->runInitialTests($adapter, $process, $logger);

        $this->assertSame($process, $actual);
        $this->assertSame($exitCode, $actual->getExitCode());
        $this->assertSame('continued', $actual->getOutput());
        $this->assertSame('diagnostic', $actual->getErrorOutput());
    }

    public static function exitCodeProvider(): iterable
    {
        yield 'successful command with stderr output' => [0];

        yield 'failed command with stderr output' => [1];
    }

    public static function versionProvider(): iterable
    {
        yield 'known version' => ['6.5.4', '6.5.4'];

        yield 'unknown version' => [null, 'unknown'];
    }

    private function runInitialTests(TestFrameworkAdapter $adapter, Process $process, TestFrameworkLogger $logger): Process
    {
        $factory = $this->createMock(InitialTestsRunProcessFactory::class);
        $factory
            ->expects($this->once())
            ->method('createProcess')
            ->with($adapter, '--stop-on-failure', ['-d memory_limit=-1'], false)
            ->willReturn($process)
        ;

        $runner = new InitialTestsRunner($factory);

        return $runner->run(
            $adapter,
            '--stop-on-failure',
            ['-d memory_limit=-1'],
            false,
            $logger,
        );
    }
}
