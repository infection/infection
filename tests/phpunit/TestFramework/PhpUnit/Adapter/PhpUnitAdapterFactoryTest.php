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

namespace Infection\Tests\TestFramework\PhpUnit\Adapter;

use Infection\Configuration\Configuration;
use Infection\FileSystem\FileSystem;
use Infection\Process\DryRunProcess;
use Infection\Process\MutantProcess;
use Infection\Process\MutantProcessContainer;
use Infection\Process\SymfonyProcessShellCommandRunner;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use Infection\TestFramework\Contracts\TestFramework;
use Infection\TestFramework\Contracts\TestFrameworkLogger;
use Infection\TestFramework\Coverage\CoverageCheckerFactory;
use Infection\TestFramework\Coverage\JUnit\JUnitReportLocator;
use Infection\TestFramework\Coverage\XmlReport\IndexXmlCoverageLocator;
use Infection\TestFramework\PhpUnit\Adapter\PhpUnitAdapter;
use Infection\TestFramework\PhpUnit\Adapter\PhpUnitAdapterFactory;
use Infection\TestFramework\TestFrameworkExtraOptionsFilter;
use Infection\Tests\Configuration\ConfigurationBuilder;
use Infection\Tests\Mutant\MutantBuilder;
use Infection\Tests\TestFramework\Contracts\CompletedProcessBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[Group('integration')]
#[CoversClass(PhpUnitAdapterFactory::class)]
final class PhpUnitAdapterFactoryTest extends TestCase
{
    public function test_it_can_create_an_adapter(): void
    {
        $adapter = $this->createAdapter(
            new SymfonyProcessShellCommandRunner(),
            $this->createStub(TestFrameworkLogger::class),
            new FileSystem(),
        );

        $this->assertInstanceOf(PhpUnitAdapter::class, $adapter);
        $this->assertSame('PHPUnit', $adapter->getName());
    }

    public function test_it_creates_a_runner_using_the_supplied_shell_runner_and_logger(): void
    {
        $result = CompletedProcessBuilder::withMinimalTestData()
            ->withStdout('phpunit output')
            ->build()
        ;

        $shellCommandRunner = $this->createMock(ShellCommandRunner::class);
        $shellCommandRunner
            ->expects($this->once())
            ->method('mustRun')
            ->willReturn('PHPUnit 12.5.0')
        ;
        $shellCommandRunner
            ->expects($this->once())
            ->method('run')
            ->willReturn($result)
        ;

        $testFrameworkLogger = $this->createMock(TestFrameworkLogger::class);
        $testFrameworkLogger
            ->expects($this->once())
            ->method('initialRunStarted')
            ->with('PHPUnit', '12.5.0')
        ;
        $testFrameworkLogger
            ->expects($this->once())
            ->method('initialRunFinished')
            ->with('PHPUnit', $result->command, 'phpunit output')
        ;

        $fileSystem = $this->createStub(FileSystem::class);
        $fileSystem
            ->method('readFile')
            ->willReturn('<phpunit/>')
        ;
        $fileSystem
            ->method('isReadableFile')
            ->willReturn(true)
        ;

        $configuration = ConfigurationBuilder::withMinimalTestData()
            ->withSkipCoverage(true)
            ->withDryRun(true)
            ->build()
        ;

        $adapter = $this->createAdapter(
            $shellCommandRunner,
            $testFrameworkLogger,
            $fileSystem,
            $configuration,
        );

        $initialRun = $adapter->executeInitialRun();

        $this->assertSame('phpunit output', $initialRun->output);
    }

    #[DataProvider('runModes')]
    public function test_it_creates_mutant_processes_for_the_configured_run_mode(bool $dryRun): void
    {
        $shellCommandRunner = $this->createMock(ShellCommandRunner::class);
        $shellCommandRunner->expects($this->once())->method('mustRun')->willReturn('PHPUnit 12.5.0');
        $shellCommandRunner->expects($this->never())->method('run');
        $fileSystem = $this->createStub(FileSystem::class);
        $fileSystem->method('readFile')->willReturn('<phpunit/>');
        $configuration = ConfigurationBuilder::withMinimalTestData()->withDryRun($dryRun)->build();
        $adapter = $this->createAdapter(
            $shellCommandRunner,
            $this->createStub(TestFrameworkLogger::class),
            $fileSystem,
            $configuration,
        );

        $container = $adapter->test(MutantBuilder::withCompleteTestData()->build());
        $this->assertInstanceOf(MutantProcessContainer::class, $container);
        $attempt = $container->getCurrent();
        $this->assertInstanceOf(MutantProcess::class, $attempt);
        $this->assertSame('PHPUnit', $attempt->getTestFrameworkName());

        $this->assertSame($dryRun, $attempt->getProcess() instanceof DryRunProcess);
    }

    public static function runModes(): iterable
    {
        yield 'normal' => [false];

        yield 'dry run' => [true];
    }

    public function test_it_has_a_name(): void
    {
        $this->assertSame('phpunit', PhpUnitAdapterFactory::getAdapterName());
    }

    public function test_it_has_an_executable(): void
    {
        $this->assertSame('phpunit', PhpUnitAdapterFactory::getExecutableName());
    }

    private function createAdapter(
        ShellCommandRunner $shellCommandRunner,
        TestFrameworkLogger $testFrameworkLogger,
        FileSystem $fileSystem,
        ?Configuration $configuration = null,
    ): TestFramework {
        $configuration ??= ConfigurationBuilder::withMinimalTestData()->build();

        return PhpUnitAdapterFactory::create(
            '/path/to/phpunit',
            '/tmp',
            __FILE__,
            '/path/to/config-dir',
            '/path/to/junit.xml',
            '/path/to/project',
            ['/path/to/project/src'],
            true,
            executeOnlyCoveringTestCases: false,
            filteredSourceFilesToMutate: [],
            mapSourceClassToTestStrategy: null,
            shellCommandRunner: $shellCommandRunner,
            sourceDirectoryBasePath: '/path/to/project',
            useWindowsFilterLimit: false,
            fileSystem: $fileSystem,
            testFrameworkLogger: $testFrameworkLogger,
            logger: $this->createStub(LoggerInterface::class),
            coverageCheckerFactory: new CoverageCheckerFactory(
                $configuration,
                JUnitReportLocator::create($fileSystem, ''),
                IndexXmlCoverageLocator::create($fileSystem, ''),
            ),
            configuration: $configuration,
            testFrameworkExtraOptionsFilter: $this->createStub(TestFrameworkExtraOptionsFilter::class),
        );
    }
}
