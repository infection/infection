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

namespace Infection\Tests\Git;

use Closure;
use Exception;
use function in_array;
use Infection\Differ\ChangedLinesRange;
use Infection\Git\CommandLineGit;
use Infection\Git\Git;
use Infection\Git\Throwable\GitDiffFailed;
use Infection\Source\Exception\NoSourceFound;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use Infection\Tests\Process\Exception\GenericProcessException;
use function is_string;
use Override;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Psr\Log\Test\TestLogger;

#[AllowMockObjectsWithoutExpectations]
#[CoversClass(CommandLineGit::class)]
final class CommandLineGitTest extends TestCase
{
    private ShellCommandRunner&MockObject $commandLineMock;

    private TestLogger $logger;

    private Git $git;

    #[Override]
    protected function setUp(): void
    {
        $this->commandLineMock = $this->createMock(ShellCommandRunner::class);
        $this->logger = new TestLogger();

        $this->git = new CommandLineGit(
            $this->commandLineMock,
            $this->logger,
        );
    }

    public function test_it_preserves_stdout_chunks_including_trailing_whitespace(): void
    {
        $expectedCommand = [
            'git',
            '--no-pager',
            '-C',
            '/project',
            '-c',
            'core.quotePath=false',
            'diff',
            '--no-ext-diff',
            '--no-color',
            '--no-relative',
            '--no-textconv',
            '--word-diff=none',
            '--unified=0',
            '--inter-hunk-context=0',
            '--src-prefix=a/',
            '--dst-prefix=b/',
            '--diff-filter=M',
            '--end-of-options',
            'main',
            '--',
            '/project/src',
            '/project/my lib',
        ];

        $this->commandLineMock
            ->expects($this->once())
            ->method('mustRun')
            ->with($expectedCommand, $this->isInstanceOf(Closure::class), null, ['GIT_DIFF_OPTS' => false])
            ->willReturnCallback(static function (array $_command, Closure $callback): string {
                $callback('out', "diff --git a/src/File.php b/src/File.php\n");
                $callback('err', "warning\n");
                $callback('out', "@@ -0,0 +1 @@\n+text  \n");

                return 'trimmed output';
            })
        ;

        $directories = ['app' => '/project/src', 'library' => '/project/my lib'];
        $diff = $this->git->getDiff('M', 'main', $directories, '/project');

        $this->assertSame("diff --git a/src/File.php b/src/File.php\n@@ -0,0 +1 @@\n+text  \n", $diff);
    }

    public function test_it_reports_a_failed_diff(): void
    {
        $this->commandLineMock
            ->method('mustRun')
            ->willThrowException(new GenericProcessException('fatal!'))
        ;

        $this->expectException(GitDiffFailed::class);
        $this->expectExceptionMessage('Could not compute the Git diff against "missing" in "/project".');

        $this->git->getDiff('AM', 'missing', ['/project/src'], '/project');
    }

    public function test_it_stops_before_diffing_when_the_repository_root_cannot_be_resolved(): void
    {
        $this->commandLineMock
            ->expects($this->once())
            ->method('mustRun')
            ->with(['git', '--no-pager', '-C', '/project', 'rev-parse', '--show-toplevel'])
            ->willThrowException(new GenericProcessException('not a repository'))
        ;

        $this->expectException(GitDiffFailed::class);

        $this->git->getChangedFilePaths('AM', 'HEAD', ['src'], '/project');
    }

    public function test_it_throws_no_code_to_mutate_exception_when_diff_is_empty(): void
    {
        $this->commandLineMock
            ->expects($this->exactly(2))
            ->method('mustRun')
            ->willReturnCallback(self::gitOutput('/repository', ''))
        ;

        $this->expectException(NoSourceFound::class);

        $this->git->getChangedFilePaths('AM', 'master', ['src/'], '/project');
    }

    public function test_it_gets_the_merge_base(): void
    {
        $expected = 'af25a159143aadacf4d875a3114014e99053430';

        $this->commandLineMock
            ->method('mustRun')
            ->with(['git', '--no-pager', 'merge-base', '--end-of-options', 'main', 'HEAD'])
            ->willReturn($expected)
        ;

        $actual = $this->git->getBaseReference('main');

        $this->assertSame($expected, $actual);
    }

    public function test_it_falls_back_to_the_given_branch_when_no_merge_base_could_be_found(): void
    {
        $exception = new GenericProcessException('fatal!');

        $expectedRecords = [
            [
                'level' => LogLevel::INFO,
                'message' => 'Could not find a common ancestor commit between "main" and "HEAD" and fell back to the base "main". This can if there is no common ancestor commit or if we are in a shallow commit.',
                'context' => ['exception' => $exception],
            ],
        ];

        $this->commandLineMock
            ->method('mustRun')
            ->with(['git', '--no-pager', 'merge-base', '--end-of-options', 'main', 'HEAD'])
            ->willThrowException($exception)
        ;

        $actual = $this->git->getBaseReference('main');

        $this->assertSame('main', $actual);
        $this->assertEquals($expectedRecords, $this->logger->records);
    }

    public function test_it_gets_the_absolute_paths_of_the_changed_files(): void
    {
        $this->commandLineMock
            ->expects($this->exactly(2))
            ->method('mustRun')
            ->with($this->logicalOr(
                ['git', '--no-pager', '-C', '/project', 'rev-parse', '--show-toplevel'],
                [
                    'git',
                    '--no-pager',
                    '-C',
                    '/project',
                    '-c',
                    'core.quotePath=false',
                    'diff',
                    '--no-ext-diff',
                    '--no-color',
                    '--no-relative',
                    '--name-only',
                    '-z',
                    '--diff-filter=AM',
                    '--end-of-options',
                    'main',
                    '--',
                    'app/',
                    'my lib/',
                ],
            ))
            ->willReturnCallback(self::gitOutput('/repository ', "project/app/A.php\0project/my lib/B.php\0"))
        ;

        $expected = [
            '/repository /project/app/A.php',
            '/repository /project/my lib/B.php',
        ];

        $actual = $this->git->getChangedFilePaths('AM', 'main', ['app/', 'my lib/'], '/project');

        $this->assertSame($expected, $actual);
    }

    /**
     * @param array<string, array<int, ChangedLinesRange>>|class-string<Exception> $expected
     */
    #[DataProvider('gitChangedLinesRangesProvider')]
    public function test_it_gets_the_changed_lines_ranges_by_absolute_file_paths(
        string $diff,
        array|string $expected,
    ): void {
        if (is_string($expected)) {
            $this->expectException($expected);
        }

        $this->commandLineMock
            ->expects($this->exactly(2))
            ->method('mustRun')
            ->willReturnCallback(self::gitOutput('/repository', $diff))
        ;

        $actual = $this->git->getChangedLinesRangesByFilePaths(
            'AM',
            'main',
            ['src', 'lib'],
            '/repository/project',
        );

        if (!is_string($expected)) {
            $this->assertEquals($expected, $actual);
        }
    }

    public static function gitChangedLinesRangesProvider(): iterable
    {
        yield 'empty diff' => [
            '',
            NoSourceFound::class,
        ];

        yield 'two changed files in a repository subdirectory' => [
            <<<'DIFF'
                diff --git a/project/src/Container.php b/project/src/Container.php
                index 2a9e281..01cbf04 100644
                --- a/project/src/Container.php
                +++ b/project/src/Container.php
                @@ -10,5 +12,7 @@ line change example
                diff --git a/project/lib/Foo.php b/project/lib/Foo.php
                --- a/project/lib/Foo.php
                +++ b/project/lib/Foo.php
                @@ -1 +1 @@
                DIFF,
            [
                '/repository/project/src/Container.php' => [ChangedLinesRange::create(12, 18)],
                '/repository/project/lib/Foo.php' => [ChangedLinesRange::create(1, 1)],
            ],
        ];
    }

    #[DataProvider('defaultGitBaseProvider')]
    public function test_it_gets_the_default_git_base(
        string|Exception $shellOutputOrException,
        string $expected,
    ): void {
        $expectedRecords = [];

        $lookup = $this->commandLineMock
            ->expects($this->once())
            ->method('mustRun')
            ->with(['git', '--no-pager', 'symbolic-ref', 'refs/remotes/origin/HEAD'])
        ;

        if (is_string($shellOutputOrException)) {
            $lookup->willReturn($shellOutputOrException);
        } else {
            $expectedRecords[] = [
                'level' => LogLevel::INFO,
                'message' => 'Could not find a symbolic reference for "refs/remotes/origin/HEAD".',
                'context' => ['exception' => $shellOutputOrException],
            ];

            $lookup->willThrowException($shellOutputOrException);
        }

        $actual = $this->git->getDefaultBase();

        $this->assertSame($expected, $actual);
        $this->assertEquals($expectedRecords, $this->logger->records);
    }

    public static function defaultGitBaseProvider(): iterable
    {
        yield 'nominal' => [
            'refs/remotes/origin/main',
            'refs/remotes/origin/main',
        ];

        yield 'invalid output' => [
            'something-unexpected',
            // We leave it alone, it is likely more correct than our fallback. in the measure
            // that if the git command couldn't figure it out, it will fail the process, so whatever
            // is returned is most likely correct.
            'something-unexpected',
        ];

        yield 'the git command failed due to the name not being a valid symbolic ref' => [
            new GenericProcessException(
                'fatal: ref testBranch is not a symbolic ref',
            ),
            Git::FALLBACK_BASE,
        ];
    }

    public function test_it_gets_the_project_directory(): void
    {
        $expected = "/path/to/project \n";

        $this->commandLineMock
            ->expects($this->once())
            ->method('mustRun')
            ->with(['git', '--no-pager', '-C', '.', 'rev-parse', '--show-toplevel'])
            ->willReturnCallback(self::gitOutput($expected, ''))
        ;

        $actual = $this->git->getProjectDirectory();

        $this->assertSame($expected, $actual);
    }

    private static function gitOutput(string $repository, string $diff): Closure
    {
        return static function (array $command, Closure $callback) use ($repository, $diff): string {
            $output = in_array('rev-parse', $command, true) ? $repository . "\n" : $diff;
            $callback('out', $output);

            return $output;
        };
    }
}
