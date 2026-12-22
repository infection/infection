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

namespace Infection\Tests\Command\Git;

use const DIRECTORY_SEPARATOR;
use Infection\Command\Git\GitChangedLinesCommand;
use Infection\Configuration\Entry\Source;
use Infection\Configuration\Schema\SchemaConfiguration;
use Infection\Console\Application;
use Infection\Container\Container;
use Infection\Differ\ChangedLinesRange;
use Infection\Git\Git;
use Infection\Git\Throwable\NoGitProjectFound;
use Infection\Tests\Configuration\Schema\SchemaConfigurationBuilder;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use PHPUnit\Framework\TestCase;
use function Safe\chdir;
use function Safe\getcwd;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Path;

#[Group('integration')]
#[CoversClass(GitChangedLinesCommand::class)]
#[AllowMockObjectsWithoutExpectations]
final class GitChangedLinesCommandTest extends TestCase
{
    private const string REFERENCE = 'xyz1234';

    private const string CONFIGURATION_PATHNAME = '/configuration/infection.json5';

    private const string FIXTURES_DIR = __DIR__ . DIRECTORY_SEPARATOR . 'Fixtures';

    private const array SOURCE_DIRECTORIES = ['src', 'lib'];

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
     * @param array<string, list<ChangedLinesRange>> $changedLines
     */
    #[DataProvider('commandExecutionProvider')]
    public function test_it_outputs_changed_lines(
        array $arguments,
        string $defaultBase,
        array $changedLines,
        string $expectedBase,
        string $expectedFilter,
        string $expectedStdout,
        string $expectedStderr,
        string $expectedDisplay,
    ): void {
        $gitMock = $this->createMock(Git::class);
        $gitMock->method('getDefaultBase')->willReturn($defaultBase);
        $gitMock
            ->method('getBaseReference')
            ->with($expectedBase)
            ->willReturn(self::REFERENCE)
        ;
        $gitMock
            ->method('getChangedLinesRangesByFilePaths')
            ->with(
                $expectedFilter,
                self::REFERENCE,
                [
                    Path::canonicalize(self::FIXTURES_DIR . '/src'),
                    Path::canonicalize(self::FIXTURES_DIR . '/lib'),
                ],
                self::FIXTURES_DIR,
            )
            ->willReturn($changedLines)
        ;

        $tester = $this->createCommandTester($gitMock);

        $tester->execute(
            $arguments,
            [
                'verbosity' => OutputInterface::VERBOSITY_VERBOSE,
                'capture_stderr_separately' => true,
            ],
        );

        $tester->assertCommandIsSuccessful();
        $this->assertSame($expectedStdout, $tester->getDisplay(normalize: true));
        $this->assertSame($expectedStderr, $tester->getErrorOutput(normalize: true));

        $tester->execute(
            $arguments,
            [
                'verbosity' => OutputInterface::VERBOSITY_VERBOSE,
            ],
        );

        $tester->assertCommandIsSuccessful();
        $this->assertSame($expectedDisplay, $tester->getDisplay(normalize: true));
    }

    public static function commandExecutionProvider(): iterable
    {
        yield 'provided base and default filter' => [
            [
                '--base' => 'origin/main',
            ],
            'defaultBase' => 'origin/default',
            'changedLines' => [
                self::FIXTURES_DIR . '/src/File1.php' => [ChangedLinesRange::create(1, 5), ChangedLinesRange::create(10, 15)],
                self::FIXTURES_DIR . '/src/File2.php' => [ChangedLinesRange::create(20, 20)],
            ],
            'expectedBase' => 'origin/main',
            'expectedFilter' => Git::DEFAULT_GIT_DIFF_FILTER,
            'expectedStdout' => <<<STDOUT
                src/File1.php: [1,5]
                src/File1.php: [10,15]
                src/File2.php: [20,20]

                STDOUT,
            'expectedStderr' => <<<STDERR
                [notice] Using the reference "xyz1234".

                STDERR,
            'expectedDisplay' => <<<DISPLAY
                [notice] Using the reference "xyz1234".
                src/File1.php: [1,5]
                src/File1.php: [10,15]
                src/File2.php: [20,20]

                DISPLAY,
        ];

        yield 'default base and default filter' => [
            [],
            'defaultBase' => 'origin/default',
            'changedLines' => [
                self::FIXTURES_DIR . '/tests/File1Test.php' => [ChangedLinesRange::create(1, 10)],
            ],
            'expectedBase' => 'origin/default',
            'expectedFilter' => Git::DEFAULT_GIT_DIFF_FILTER,
            'expectedStdout' => <<<STDOUT
                tests/File1Test.php: [1,10]

                STDOUT,
            'expectedStderr' => <<<STDERR
                [notice] No base found. Using the default base "origin/default".
                [notice] Using the reference "xyz1234".

                STDERR,
            'expectedDisplay' => <<<DISPLAY
                [notice] No base found. Using the default base "origin/default".
                [notice] Using the reference "xyz1234".
                tests/File1Test.php: [1,10]

                DISPLAY,
        ];

        yield 'trimmed base option' => [
            [
                '--base' => '  feature/test  ',
            ],
            'defaultBase' => 'origin/default',
            'changedLines' => [
                self::FIXTURES_DIR . '/src/Test.php' => [ChangedLinesRange::create(1, 1)],
            ],
            'expectedBase' => 'feature/test',
            'expectedFilter' => Git::DEFAULT_GIT_DIFF_FILTER,
            'expectedStdout' => <<<STDOUT
                src/Test.php: [1,1]

                STDOUT,
            'expectedStderr' => <<<STDERR
                [notice] Using the reference "xyz1234".

                STDERR,
            'expectedDisplay' => <<<DISPLAY
                [notice] Using the reference "xyz1234".
                src/Test.php: [1,1]

                DISPLAY,
        ];

        yield 'trimmed filter option' => [
            [
                '--base' => 'origin/main',
                '--filter' => '  D  ',
            ],
            'defaultBase' => 'origin/default',
            'changedLines' => [
                self::FIXTURES_DIR . '/src/Deleted.php' => [ChangedLinesRange::create(1, 100)],
            ],
            'expectedBase' => 'origin/main',
            'expectedFilter' => 'D',
            'expectedStdout' => <<<STDOUT
                src/Deleted.php: [1,100]

                STDOUT,
            'expectedStderr' => <<<STDERR
                [notice] Using the reference "xyz1234".

                STDERR,
            'expectedDisplay' => <<<DISPLAY
                [notice] Using the reference "xyz1234".
                src/Deleted.php: [1,100]

                DISPLAY,
        ];
    }

    /**
     * @param array<string, string> $arguments
     * @param non-empty-string|null $repository
     */
    #[DataProvider('diffFileProvider')]
    #[WithEnvironmentVariable('GITHUB_WORKSPACE')]
    #[WithEnvironmentVariable('CI_PROJECT_DIR')]
    public function test_it_outputs_changed_lines_from_a_diff_file(
        array $arguments,
        ?string $repository,
        int $expectedGitLookups,
        string $expectedStdout,
        string $expectedStderr,
    ): void {
        $git = $this->createGitMockForDiffFile($repository, $expectedGitLookups);
        $tester = $this->createCommandTester($git);

        $tester->execute(
            $arguments,
            [
                'verbosity' => OutputInterface::VERBOSITY_VERBOSE,
                'capture_stderr_separately' => true,
            ],
        );

        $tester->assertCommandIsSuccessful();
        $this->assertSame($expectedStdout, $tester->getDisplay(normalize: true));
        $this->assertSame($expectedStderr, $tester->getErrorOutput(normalize: true));
    }

    public static function diffFileProvider(): iterable
    {
        $diffFile = '../../../Fixtures/Files/git-diff-file/changes.diff';

        yield 'repository subdirectory and diff file path with surrounding whitespace' => [
            'arguments' => ['diff-file' => ' ' . $diffFile . ' '],
            'repository' => __DIR__,
            'expectedGitLookups' => 1,
            'expectedStdout' => "../src/Foo.php: [10,12]\n",
            'expectedStderr' => "[notice] Using the Git repository root.\n",
        ];

        yield 'diff file without Git' => [
            'arguments' => ['diff-file' => $diffFile],
            'repository' => null,
            'expectedGitLookups' => 1,
            'expectedStdout' => "src/Foo.php: [10,12]\n",
            'expectedStderr' => "[notice] Using the current working directory.\n",
        ];

        yield 'diff file with a relative root' => [
            'arguments' => ['diff-file' => $diffFile, '--git-diff-root' => '..'],
            'repository' => null,
            'expectedGitLookups' => 0,
            'expectedStdout' => "../src/Foo.php: [10,12]\n",
            'expectedStderr' => "[notice] Using the explicitly specified Git diff root.\n",
        ];
    }

    #[DataProvider('invalidInputProvider')]
    public function test_it_rejects_invalid_input(
        string $arguments,
        InvalidArgumentException|IOException $expected,
    ): void {
        $command = $this->createCommand($this->createStub(Git::class));
        $input = new StringInput('git:changed-lines ' . $arguments);

        $this->expectExceptionObject($expected);

        $command->run($input, new NullOutput());
    }

    public static function invalidInputProvider(): iterable
    {
        yield 'blank base' => [
            '--base="   "',
            new InvalidArgumentException('Expected a non-blank value for the option "--base".'),
        ];

        yield 'blank filter' => [
            '--base=origin/main --filter="   "',
            new InvalidArgumentException('Expected a non-blank value for the option "--base".'),
        ];

        yield 'Git diff root alone' => [
            '--git-diff-root=..',
            new InvalidArgumentException('The option "--git-diff-root" requires the diff file argument.'),
        ];

        yield 'diff file with a blank root' => [
            '../../../Fixtures/Files/git-diff-file/changes.diff --git-diff-root=" "',
            new InvalidArgumentException('The Git diff root cannot be blank.'),
        ];

        yield 'blank diff file path' => [
            '"   "',
            new InvalidArgumentException('Expected a non-blank path for the diff file argument.'),
        ];

        yield 'diff file with an explicit base' => [
            'changes.diff --base=origin/main',
            new InvalidArgumentException('The diff file argument cannot be combined with "--base" or "--filter".'),
        ];

        yield 'diff file with an explicit default filter' => [
            'changes.diff --filter=' . Git::DEFAULT_GIT_DIFF_FILTER,
            new InvalidArgumentException('The diff file argument cannot be combined with "--base" or "--filter".'),
        ];

        yield 'option after the argument separator' => [
            '-- --base',
            new IOException(Path::join(self::FIXTURES_DIR, '--base')),
        ];
    }

    /**
     * @param non-empty-string|null $repository
     */
    private function createGitMockForDiffFile(?string $repository, int $expectedGitLookups): Git
    {
        $git = $this->createMock(Git::class);
        $git
            ->expects($this->exactly($expectedGitLookups))
            ->method('getProjectDirectory')
            ->willReturnCallback(
                static fn (): string => $repository ?? throw NoGitProjectFound::create(null),
            )
        ;
        $git
            ->expects($this->never())
            ->method('getChangedLinesRangesByFilePaths')
        ;

        return $git;
    }

    private function createCommandTester(Git $git): CommandTester
    {
        return new CommandTester($this->createCommand($git));
    }

    private function createCommand(Git $git): GitChangedLinesCommand
    {
        $container = Container::create();
        $container->set(Git::class, static fn (): Git => $git);
        $container->set(SchemaConfiguration::class, self::createSchemaConfiguration(...));

        $application = new Application($container);

        $command = new GitChangedLinesCommand();
        $command->setApplication($application);

        return $command;
    }

    private function createSchemaConfiguration(): SchemaConfiguration
    {
        return SchemaConfigurationBuilder::withMinimalTestData()
            ->withPathname(self::CONFIGURATION_PATHNAME)
            ->withSource(
                new Source(
                    self::SOURCE_DIRECTORIES,
                    ['tests'],
                ),
            )
            ->build()
        ;
    }
}
