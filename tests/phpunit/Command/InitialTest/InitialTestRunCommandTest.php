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

namespace Infection\Tests\Command\InitialTest;

use Infection\Command\InitialTest\InitialTestRunCommand;
use Infection\Configuration\SourceFilter\GitDiffFilter;
use Infection\Configuration\SourceFilter\PlainFilter;
use Infection\Configuration\SourceFilter\SourceFileFilter;
use Infection\Console\Application;
use Infection\Container\Container;
use Infection\Event\EventDispatcher\EventDispatcher;
use Infection\Event\EventDispatcher\SyncEventDispatcher;
use Infection\Event\Events\ArtefactCollection\InitialTestExecution\InitialTestSuiteWasFinished;
use Infection\Event\Events\ArtefactCollection\InitialTestExecution\InitialTestSuiteWasStarted;
use Infection\Framework\Str;
use Infection\Git\Git;
use Infection\TestFramework\CombinedTestFramework;
use Infection\TestFramework\Common\Throwable\InitialTestsFailed;
use Infection\TestFramework\Contracts\InitialRunResults;
use Infection\TestFramework\Contracts\TestFramework;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use function Safe\chdir;
use function Safe\getcwd;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

#[AllowMockObjectsWithoutExpectations]
#[Group('integration')]
#[WithEnvironmentVariable('GITHUB_ACTIONS', 'true')]
#[CoversClass(InitialTestRunCommand::class)]
final class InitialTestRunCommandTest extends TestCase
{
    private const string FIXTURES_DIR = __DIR__ . '/Fixtures';

    private string $cwd = '';

    #[Override]
    protected function setUp(): void
    {
        $this->cwd = getcwd();
        chdir(self::FIXTURES_DIR);
    }

    #[Override]
    protected function tearDown(): void
    {
        chdir($this->cwd);
    }

    /**
     * @param array<string, string> $arguments
     */
    #[DataProvider('successfulCommandExecutionProvider')]
    public function test_it_executes_the_initial_tests(
        array $arguments,
        string $expectedStdout,
        string $expectedStderr,
        string $expectedDisplay,
    ): void {
        $tester = $this->createCommandTester();

        [
            $actualStdout,
            $actualStderr,
            $actualDisplay,
        ] = $this->executeCommand($tester, $arguments);

        $this->assertSame($expectedStdout, $actualStdout);
        $this->assertSame($expectedStderr, $actualStderr);
        $this->assertSame($expectedDisplay, $actualDisplay);
    }

    public function test_it_executes_the_combined_initial_run(): void
    {
        $staticAnalysis = $this->createMock(TestFramework::class);
        $staticAnalysis
            ->expects($this->once())
            ->method('executeInitialRun')
            ->willReturn(new InitialRunResults('static analysis output', null))
        ;

        $tester = $this->createCommandTester(staticAnalysis: $staticAnalysis);

        $exitCode = $tester->execute([]);

        $this->assertSame(0, $exitCode);
    }

    public static function successfulCommandExecutionProvider(): iterable
    {
        yield 'default parameters with successful tests' => [
            'arguments' => [],
            'expectedStdout' => <<<STDOUT

                Running initial tests with DemoTestFramework version 1.0
                Command executed:
                test-framework initialConfig

                 [OK] Initial test run successfully executed.


                STDOUT,
            'expectedStderr' => <<<STDERR

                STDERR,
            'expectedDisplay' => <<<DISPLAY

                Running initial tests with DemoTestFramework version 1.0
                Command executed:
                test-framework initialConfig

                 [OK] Initial test run successfully executed.


                DISPLAY,
        ];
    }

    /**
     * @param array<string, string> $arguments
     */
    #[DataProvider('failingCommandExecutionProvider')]
    public function test_it_executes_the_initial_tests_with_failing_tests(
        array $arguments,
        InitialTestsFailed $expected,
    ): void {
        $tester = $this->createCommandTester($expected);

        $this->expectExceptionObject($expected);

        $tester->execute(
            $arguments,
            [
                'verbosity' => OutputInterface::VERBOSITY_VERBOSE,
                'capture_stderr_separately' => true,
            ],
        );
    }

    public static function failingCommandExecutionProvider(): iterable
    {
        yield 'default parameters with failing tests' => [
            'arguments' => [],
            'expected' => new InitialTestsFailed(
                <<<'MESSAGE'
                    Project tests must be in a passing state before running Infection.

                    DemoTestFramework reported an exit code of 123.
                    Refer to the DemoTestFramework's output below:
                    STDOUT:
                    <processOutput>
                    STDERR:
                    <processErrorOutput>
                    MESSAGE,
            ),
        ];
    }

    /**
     * @param array<string, string|bool|list<string>> $arguments
     */
    #[DataProvider('sourceFilterProvider')]
    public function test_it_uses_the_requested_source_filter(
        array $arguments,
        ?SourceFileFilter $expected,
        string $expectedGitBase = 'main',
    ): void {
        $tester = $this->createCommandTester(
            expectedSourceFilter: $expected,
            expectedGitBase: $expectedGitBase,
        );

        $tester->execute($arguments);

        $tester->assertCommandIsSuccessful('The initial test run should accept the requested source filter.');
    }

    public static function sourceFilterProvider(): iterable
    {
        yield 'the filter option selects source files' => [
            ['--filter' => 'Foo.php,Bar.php'],
            new PlainFilter([
                'Foo.php',
                'Bar.php',
            ]),
        ];

        yield 'positional paths select source files' => [
            ['paths' => [
                'Foo.php',
                'Bar.php',
            ]],
            new PlainFilter([
                'Foo.php',
                'Bar.php',
            ]),
        ];

        yield 'ambiguous short name also supplies a source filter' => [
            ['paths' => ['SomeClass']],
            new PlainFilter(['SomeClass']),
        ];

        yield 'method selector and function names with a source path' => [
            [
                'paths' => [
                    'Foo.php',
                    'SomeClass::method',
                    'calculateInvoiceTotal',
                    'App\Billing\calculateInvoiceTotal',
                    '\calculateInvoiceTotal',
                    '\App\Billing\calculateInvoiceTotal',
                ],
            ],
            new PlainFilter([
                'Foo.php',
                'calculateInvoiceTotal',
            ]),
        ];

        yield 'method selector and qualified function names with a test path' => [
            [
                'paths' => [
                    '../InitialTestRunCommandTest.php',
                    'SomeClass::method',
                    'App\Billing\calculateInvoiceTotal',
                    '\calculateInvoiceTotal',
                    '\App\Billing\calculateInvoiceTotal',
                ],
            ],
            null,
        ];

        yield 'Git filtering resolves the default base' => [
            ['--git-diff-filter' => 'AM'],
            new GitDiffFilter(
                'AM',
                '<refinedGitReference>',
            ),
        ];

        yield 'Git filtering uses the requested base' => [
            [
                '--git-diff-filter' => 'A',
                '--git-diff-base' => 'feature-base',
            ],
            new GitDiffFilter(
                'A',
                '<refinedGitReference>',
            ),
            'feature-base',
        ];

        yield 'Git line filtering uses the default Git filter' => [
            [
                '--git-diff-lines' => true,
                '--git-diff-base' => 'main',
            ],
            new GitDiffFilter(
                Git::DEFAULT_GIT_DIFF_FILTER,
                '<refinedGitReference>',
            ),
        ];
    }

    /**
     * @param list<string> $paths
     * @param array<string, string> $extraArguments
     */
    #[DataProvider('symbolSelectorsProvider')]
    public function test_it_rejects_source_symbol_selectors_before_running_tests(
        array $paths,
        array $extraArguments = [],
    ): void {
        $testFramework = $this->createMock(TestFramework::class);
        $testFramework
            ->expects($this->never())
            ->method('executeInitialRun')
        ;

        $container = Container::create()->cloneWithService(
            TestFramework::class,
            $testFramework,
        );
        $application = new Application($container);
        $tester = new CommandTester($application->find('initial-test:run'));

        $this->expectExceptionObject(
            new InvalidArgumentException(
                'Source symbol selectors have no effect on the initial test run and cannot be used on their own with initial-test:run. They are accepted alongside source or test paths so the same arguments can be reused from the run command.',
            ),
        );

        $tester->execute([
            'paths' => $paths,
            ...$extraArguments,
        ]);
    }

    public static function symbolSelectorsProvider(): iterable
    {
        yield 'explicit class selector' => [
            ['\SomeClass'],
        ];

        yield 'method selector with explicit test-framework arguments' => [
            ['SomeClass::method'],
            ['--test-framework-extra-args' => '--filter=testSomething'],
        ];

        yield 'method selector alone' => [
            ['SomeClass::method'],
        ];

        yield 'namespaced function name alone' => [
            ['App\Billing\calculateInvoiceTotal'],
        ];

        yield 'explicit global function name alone' => [
            ['\calculateInvoiceTotal'],
        ];

        yield 'fully qualified function name alone' => [
            ['\App\Billing\calculateInvoiceTotal'],
        ];
    }

    private function createCommandTester(
        ?InitialTestsFailed $failure = null,
        ?SourceFileFilter $expectedSourceFilter = null,
        string $expectedGitBase = 'main',
        ?TestFramework $staticAnalysis = null,
    ): CommandTester {
        $gitMock = $this->createGitMock($expectedSourceFilter, $expectedGitBase);

        $testFrameworkMock = $this->createTestFrameworkMock();

        $eventDispatcher = new SyncEventDispatcher();

        $executeInitialRunExpectation = $testFrameworkMock
            ->expects($this->once())
            ->method('executeInitialRun')
        ;

        if ($failure !== null) {
            $executeInitialRunExpectation->willThrowException($failure);
        } else {
            $executeInitialRunExpectation->willReturnCallback(
                static function () use ($eventDispatcher): InitialRunResults {
                    $eventDispatcher->dispatch(new InitialTestSuiteWasStarted('DemoTestFramework', '1.0'));
                    $eventDispatcher->dispatch(new InitialTestSuiteWasFinished('DemoTestFramework', 'test-framework initialConfig', ''));

                    return new InitialRunResults('', null);
                },
            );
        }

        $container = Container::create()
            ->cloneWithService(Git::class, $gitMock)
            ->cloneWithService(EventDispatcher::class, $eventDispatcher)
        ;

        $container->set(
            TestFramework::class,
            function (Container $container) use ($testFrameworkMock, $expectedSourceFilter): TestFramework {
                $this->assertEquals(
                    $expectedSourceFilter,
                    $container->getConfiguration()->sourceFilter->fileFilter,
                    'The initial test run should use the requested source filter.',
                );

                return $testFrameworkMock;
            },
        );

        if ($staticAnalysis !== null) {
            $container->set(
                CombinedTestFramework::class,
                static fn (Container $container): CombinedTestFramework => new CombinedTestFramework(
                    $container->getTestFramework(),
                    $staticAnalysis,
                ),
            );
        }

        $application = new Application($container);

        $command = new InitialTestRunCommand();
        $command->setApplication($application);

        return new CommandTester($command);
    }

    /**
     * @param array<string, string> $arguments
     *
     * @return array{string, string, string}
     */
    private function executeCommand(
        CommandTester $commandTester,
        array $arguments,
    ): array {
        $commandTester->execute(
            $arguments,
            [
                'verbosity' => OutputInterface::VERBOSITY_VERBOSE,
                'capture_stderr_separately' => true,
            ],
        );

        $stdout = Str::rTrimLines($commandTester->getDisplay(normalize: true));
        $stderr = Str::rTrimLines($commandTester->getErrorOutput(normalize: true));

        $secondCommandTester = $this->createCommandTester();
        $secondCommandTester->execute(
            $arguments,
            [
                'verbosity' => OutputInterface::VERBOSITY_VERBOSE,
            ],
        );

        $secondCommandTester->assertCommandIsSuccessful();

        $display = Str::rTrimLines($secondCommandTester->getDisplay(normalize: true));

        return [
            $stdout,
            $stderr,
            $display,
        ];
    }

    private function createGitMock(
        ?SourceFileFilter $expectedSourceFilter,
        string $expectedGitBase,
    ): Git&MockObject {
        $gitMock = $this->createMock(Git::class);

        $gitMock
            ->method('getDefaultBase')
            ->willReturn('main')
        ;

        $gitMock
            ->expects(
                $expectedSourceFilter instanceof GitDiffFilter
                    ? $this->once()
                    : $this->never(),
            )
            ->method('getBaseReference')
            ->with($expectedGitBase)
            ->willReturn('<refinedGitReference>')
        ;

        return $gitMock;
    }

    private function createTestFrameworkMock(): TestFramework&MockObject
    {
        $testFrameworkMock = $this->createMock(TestFramework::class);

        $testFrameworkMock
            ->method('getName')
            ->willReturn('DemoTestFramework')
        ;
        $testFrameworkMock
            ->method('getVersion')
            ->willReturn('1.0')
        ;

        return $testFrameworkMock;
    }
}
