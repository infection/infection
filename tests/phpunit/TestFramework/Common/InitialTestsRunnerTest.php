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

namespace Infection\Tests\TestFramework\Common;

use Closure;
use Composer\XdebugHandler\XdebugHandler;
use function extension_loaded;
use Infection\AbstractTestFramework\InvalidVersion;
use Infection\Framework\OperatingSystem;
use Infection\TestFramework\Common\InitialTestsRunner;
use Infection\TestFramework\Common\Throwable\InitialTestsFailed;
use Infection\TestFramework\Contracts\CompletedProcess;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use Infection\TestFramework\Contracts\TestFramework;
use Infection\TestFramework\Contracts\TestFrameworkLogger;
use Infection\Tests\TestFramework\Contracts\CompletedProcessBuilder;
use Infection\Tests\TestingUtility\PHPUnit\ExpectsThrowables;
use Override;
use const PHP_SAPI;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;

#[CoversClass(InitialTestsRunner::class)]
final class InitialTestsRunnerTest extends TestCase
{
    use ExpectsThrowables;

    private ShellCommandRunner&MockObject $shellCommandRunner;

    private TestFrameworkLogger&MockObject $logger;

    private InitialTestsRunner $runner;

    private TestFramework&MockObject $testFramework;

    #[Override]
    protected function setUp(): void
    {
        $this->shellCommandRunner = $this->createMock(ShellCommandRunner::class);
        $this->logger = $this->createMock(TestFrameworkLogger::class);
        $this->runner = new InitialTestsRunner($this->shellCommandRunner, $this->logger);
        $this->testFramework = $this->createMock(TestFramework::class);
    }

    #[DataProvider('initialRunProvider')]
    public function test_it_runs_the_command_and_reports_progress(
        ?string $version,
        string $expectedVersion,
        bool $skipCoverage,
        bool $useDefaultCoverage = false,
    ): void {
        $this->testFramework
            ->expects($this->once())
            ->method('getName')
            ->willReturn('PHPUnit')
        ;

        $versionExpectation = $this->testFramework
            ->expects($this->once())
            ->method('getVersion')
        ;

        if ($version === null) {
            $versionExpectation->willThrowException(
                new InvalidVersion('Invalid version output.'),
            );
        } else {
            $versionExpectation->willReturn($version);
        }

        $command = ['php', '-d', 'memory_limit=-1', 'phpunit', '--configuration=some config.xml'];
        $executedCommand = ['/usr/bin/php', '-d', 'memory_limit=-1', 'phpunit', '--configuration=some config.xml'];

        $expected = CompletedProcessBuilder::withMinimalTestData()
            ->withCommand($executedCommand)
            ->withStdout('pingpong')
            ->withStderr('warning')
            ->build()
        ;

        $expectedEnv = $skipCoverage
            || extension_loaded('pcov')
            || PHP_SAPI === 'phpdbg'
            || (!extension_loaded('xdebug') && XdebugHandler::getSkippedVersion() === '')
            ? []
            : ['XDEBUG_MODE' => 'coverage'];

        $this->logger
            ->expects($this->once())
            ->id('started')
            ->method('initialRunStarted')
            ->with('PHPUnit', $expectedVersion)
        ;
        $this->logger
            ->expects($this->exactly(3))
            ->after('started')
            ->id('progressed')
            ->method('initialRunProgressed')
            ->with('PHPUnit')
        ;
        $this->logger
            ->expects($this->once())
            ->after('progressed')
            ->method('initialRunFinished')
            ->with('PHPUnit', $executedCommand, 'pingpong')
        ;

        $this->shellCommandRunner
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

        $actual = $useDefaultCoverage
            ? $this->runner->run($this->testFramework, $command)
            : $this->runner->run($this->testFramework, $command, $skipCoverage);

        $this->assertSame($expected, $actual);
    }

    #[DataProvider('failureProvider')]
    public function test_it_reports_failed_initial_runs(
        string $testFrameworkType,
        ?string $recommendations,
    ): void {
        $command = ['phpunit'];
        $executedCommand = ['/usr/bin/php', '/path with spaces/phpunit'];
        $commandLine = OperatingSystem::isWindows()
            ? '/usr/bin/php "/path with spaces/phpunit"'
            : "'/usr/bin/php' '/path with spaces/phpunit'";

        $process = CompletedProcessBuilder::withMinimalTestData()
            ->withCommand($executedCommand)
            ->withExitCode(3)
            ->withStdout('failed tests')
            ->withStderr('diagnostic')
            ->build()
        ;

        $this->testFramework
            ->expects($this->once())
            ->method('getName')
            ->willReturn('Framework')
        ;

        $this->shellCommandRunner
            ->expects($this->once())
            ->method('run')
            ->with($command, $this->isInstanceOf(Closure::class), null, [], null, null, null, false)
            ->willReturn($process)
        ;

        $this->logger
            ->expects($this->once())
            ->method('initialRunFinished')
            ->with('Framework', $executedCommand, 'failed tests')
        ;

        $getFailureRecommendations = $recommendations === null
            ? null
            : function (string $actualCommandLine) use ($commandLine, $recommendations): string {
                $this->assertSame($commandLine, $actualCommandLine);

                return $recommendations;
            };

        $expectedMessage = <<<MESSAGE
            Project {$testFrameworkType} must be in a passing state before running Infection.
            {$recommendations}
            Framework reported an exit code of 3.
            Refer to the Framework's output below:
            STDOUT:
            failed tests
            STDERR:
            diagnostic
            MESSAGE;

        $this->expectException(InitialTestsFailed::class);
        $this->expectExceptionMessage($expectedMessage);

        $this->runner->run(
            $this->testFramework,
            $command,
            testFrameworkType: $testFrameworkType,
            buildFailureRecommendations: $getFailureRecommendations,
        );
    }

    public function test_it_reports_process_errors_as_initial_test_failures(): void
    {
        $command = ['phpunit'];
        $failure = new RuntimeException('The process could not be started.', 17);

        $this->testFramework
            ->expects($this->once())
            ->method('getName')
            ->willReturn('PHPUnit')
        ;
        $this->testFramework
            ->expects($this->once())
            ->method('getVersion')
            ->willReturn('6.5.4')
        ;

        $this->logger
            ->expects($this->once())
            ->method('initialRunStarted')
            ->with('PHPUnit', '6.5.4')
        ;
        $this->logger
            ->expects($this->never())
            ->method('initialRunProgressed')
        ;
        $this->logger
            ->expects($this->never())
            ->method('initialRunFinished')
        ;

        $this->shellCommandRunner
            ->expects($this->once())
            ->method('run')
            ->with(
                $command,
                $this->isInstanceOf(Closure::class),
                null,
                [],
                null,
                null,
                null,
                false,
            )
            ->willThrowException($failure)
        ;

        $exception = $this->expectToThrow(
            fn (): CompletedProcess => $this->runner->run($this->testFramework, $command),
        );

        $this->assertInstanceOf(InitialTestsFailed::class, $exception);
        $this->assertSame('The process could not be started.', $exception->getMessage());
        $this->assertSame(17, $exception->getCode());
        $this->assertSame($failure, $exception->getPrevious());
    }

    public function test_it_does_not_request_failure_recommendations_for_successful_runs(): void
    {
        $this->testFramework
            ->expects($this->once())
            ->method('getName')
            ->willReturn('Framework')
        ;

        $this->logger
            ->expects($this->once())
            ->method('initialRunStarted')
        ;

        $process = CompletedProcessBuilder::withMinimalTestData()->build();

        $this->shellCommandRunner
            ->expects($this->once())
            ->method('run')
            ->willReturn($process)
        ;

        $actual = $this->runner->run(
            $this->testFramework,
            ['phpunit'],
            buildFailureRecommendations: fn (): never => $this->fail('A successful initial run does not need failure recommendations.'),
        );

        $this->assertSame($process, $actual);
    }

    public static function failureProvider(): iterable
    {
        yield 'test failure without recommendations' => ['tests', null];

        yield 'test failure with recommendations' => ['tests', 'Check the test configuration.'];

        yield 'static-analysis failure' => ['static analysis', null];
    }

    public static function initialRunProvider(): iterable
    {
        yield 'coverage with a known version' => ['6.5.4', '6.5.4', false];

        yield 'coverage with an unknown version' => [null, 'unknown', false];

        yield 'coverage skipped by default' => ['6.5.4', '6.5.4', true, true];

        yield 'coverage skipped' => ['6.5.4', '6.5.4', true];
    }
}
