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

namespace Infection\Tests\Testing\TestFramework\Debug;

use function array_slice;
use Infection\Framework\OperatingSystem;
use Infection\TestFramework\Common\InitialTestsRunner;
use Infection\TestFramework\Common\Process\DryRunAwareProcessFactory;
use Infection\TestFramework\Common\Throwable\InitialTestsFailed;
use Infection\TestFramework\Contracts\InitialRunResults;
use Infection\Testing\TestFramework\Debug\DebugCommandLine;
use Infection\Testing\TestFramework\Debug\DebugStaticAnalysisAdapter;
use Infection\Tests\Mutant\MutantBuilder;
use Infection\Tests\TestFramework\Contracts\CompletedProcessBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\PhpExecutableFinder;

#[CoversClass(DebugStaticAnalysisAdapter::class)]
final class DebugStaticAnalysisAdapterTest extends TestCase
{
    public function test_it_builds_debug_processes(): void
    {
        $adapter = $this->createAdapter($this->createStub(InitialTestsRunner::class));
        $mutant = MutantBuilder::withMinimalTestData()->build();

        $container = $adapter->test($mutant);
        $this->assertTrue($container->isCold());
        $mutantProcess = $container->getCurrent();
        $process = $mutantProcess->getProcess();
        $hash = $mutant->getMutation()->getHash();

        $expectedCommandPrefix = OperatingSystem::isWindows()
            ? "/php /debug.php --stage static-analysis-mutant --log /tmp/infection --mutationHash {$hash} --command "
            : "'/php' '/debug.php' '--stage' 'static-analysis-mutant' '--log' '/tmp/infection' '--mutationHash' '{$hash}' '--command' ";

        $this->assertSame($mutant, $mutantProcess->getMutant());
        $this->assertStringStartsWith($expectedCommandPrefix, $process->getCommandLine());
        $this->assertSame(10.0, $process->getTimeout());
        $this->assertFalse($process->isStarted());
        $process->start();
        $mutantProcess->markAsFinished(1.0);
        $this->assertFalse($container->hasNext());
    }

    public function test_it_executes_the_initial_run(): void
    {
        $runner = $this->createMock(InitialTestsRunner::class);
        $adapter = $this->createAdapter($runner);
        $process = CompletedProcessBuilder::withMinimalTestData()->withStdout('Analysis passed.')->build();
        $result = new InitialRunResults('Analysis passed.', null);
        $runner
            ->expects($this->once())
            ->method('run')
            ->with(
                $adapter,
                $this->callback(function (array $command): bool {
                    $expected = [
                        '/php',
                        '/debug.php',
                        '--stage',
                        'static-analysis-initial',
                        '--log',
                        '/tmp/infection',
                    ];
                    $actual = array_slice($command, 0, 6);

                    $this->assertSame($expected, $actual);

                    return true;
                }),
                true,
                'static analysis',
            )
            ->willReturn($process)
        ;

        $this->assertEquals($result, $adapter->executeInitialRun());
    }

    public function test_it_preserves_initial_run_failures(): void
    {
        $runner = $this->createMock(InitialTestsRunner::class);
        $adapter = $this->createAdapter($runner);
        $process = CompletedProcessBuilder::withMinimalTestData()
            ->withExitCode(3)
            ->build()
        ;
        $failure = InitialTestsFailed::fromCompletedProcess($process, 'Debug', 'static analysis', '');
        $runner
            ->expects($this->once())
            ->method('run')
            ->with($adapter, $this->isArray(), true, 'static analysis')
            ->willThrowException($failure)
        ;

        $this->expectExceptionObject($failure);

        $adapter->executeInitialRun();
    }

    public function test_it_exposes_its_identity_and_requirements(): void
    {
        $adapter = $this->createAdapter($this->createStub(InitialTestsRunner::class));

        $this->assertSame('Debug', $adapter->getName());
        $this->assertSame('1.0.0', $adapter->getVersion());
        $this->assertFalse($adapter->hasJUnitReport());
        $adapter->checkRequirements();
    }

    private function createAdapter(InitialTestsRunner $runner): DebugStaticAnalysisAdapter
    {
        $phpExecutableFinder = $this->createStub(PhpExecutableFinder::class);
        $phpExecutableFinder
            ->method('find')
            ->willReturn('/php')
        ;

        return new DebugStaticAnalysisAdapter(
            new DryRunAwareProcessFactory(true),
            '/debug.php',
            '/tmp/infection',
            10.,
            new DebugCommandLine($phpExecutableFinder),
            $runner,
        );
    }
}
