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

use function implode;
use Infection\Differ\ChangedLinesParser;
use Infection\Differ\ChangedLinesRange;
use Infection\Git\CommandLineGit;
use Infection\Git\Git;
use Infection\Git\Throwable\GitDiffFailed;
use Infection\Git\Throwable\NoGitProjectFound;
use Infection\Process\SymfonyProcessShellCommandRunner;
use Infection\Tests\FileSystem\FileSystemTestCase;
use Infection\Tests\TestingUtility\FS;
use Infection\Tests\TestingUtility\GitRepositorySetup;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresOperatingSystem;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use function Safe\chdir;
use function sprintf;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Webmozart\Assert\Assert;

/**
 * This is an integration to smoke test that the adapter works. More accurate
 * and detailed tests can be found in the unit test CommandLineGitTest.
 */
#[Group('integration')]
#[CoversClass(CommandLineGit::class)]
final class CommandLineGitIntegrationTest extends FileSystemTestCase
{
    use GitRepositorySetup;

    // https://github.com/infection/infection/commit/40d08afda22d5fe6d0d87ffb95fd609dcb01992a
    // At minimum we will have the following files in the entire output:
    // - src/Git/CommandLineGit.php
    // - src/Git/Git.php
    // - src/Process/SymfonyProcessShellCommandRunner.php
    // - tests/phpunit/AutoReview/ProjectCode/ProjectCodeProvider.php
    // - tests/phpunit/Differ/FilesDiffChangedLinesTest.php
    // - tests/phpunit/Git/CommandLineGitIntegrationTest.php
    // - tests/phpunit/Git/CommandLineGitTest.php
    // - tests/phpunit/Process/SymfonyProcessShellCommandRunnerTest.php
    private const string COMMIT_REFERENCE = '40d08afda22d5fe6d0d87ffb95fd609dcb01992a';

    private const string BAD_COMMIT_REFERENCE = '40d08afda22d5fe6d0d87ffb95fd609dcb01992a40d08afda22d5fe6d0d87ffb95fd609dcb01992a';

    private static bool $commitReferenceExists;

    private Git $git;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        if (!self::checkIfCommitReferenceExists(self::COMMIT_REFERENCE)) {
            self::markTestSkipped('Commit reference not found. It may require more history.');
        }
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        chdir($this->cwd);

        $this->git = new CommandLineGit(
            new SymfonyProcessShellCommandRunner(),
        );
    }

    public function test_it_gets_the_absolute_paths_of_the_changed_files(): void
    {
        $this->skipIfCommitReferenceIsNotAvailable();

        $output = $this->git->getChangedFilePaths(
            'AM',
            self::COMMIT_REFERENCE,
            ['src/Git'],
            $this->getWorkingDirectory(),
        );

        $expectedFiles = [
            $this->cwd . '/src/Git/CommandLineGit.php',
            $this->cwd . '/src/Git/Git.php',
        ];

        foreach ($expectedFiles as $expectedFile) {
            $this->assertContains(
                $expectedFile,
                $output,
                implode("\n", $output),
            );
        }
    }

    public function test_it_exports_repository_relative_paths_from_a_nested_configuration_directory(): void
    {
        $project = $this->tmp . '/project';
        $file = $project . '/src/Résumé.php';
        FS::dumpFile($file, "first\nold\nunchanged\nold\n");
        FS::dumpFile($this->tmp . '/.gitattributes', "*.php diff=custom\n");
        self::initializeGitRepository($this->tmp);
        self::commitGitChanges($this->tmp, 'baseline');

        self::runGit($this->tmp, ['config', 'core.quotePath', 'true']);
        self::runGit($this->tmp, ['config', 'diff.noprefix', 'true']);
        self::runGit($this->tmp, ['config', 'diff.interHunkContext', '3']);
        self::runGit($this->tmp, ['config', 'diff.custom.textconv', "sed '1d'"]);

        FS::dumpFile($file, "first\nnew\nunchanged\nnew  \n");

        $directories = [$project . '/src'];
        $paths = $this->git->getChangedFilePaths('M', 'HEAD', $directories, $project);
        $diff = $this->git->getDiff('M', 'HEAD', $directories, $project);
        $savedRanges = ChangedLinesParser::parseDiffFile($diff, $this->tmp);
        $liveRanges = $this->git->getChangedLinesRangesByFilePaths('M', 'HEAD', $directories, $project);

        $this->assertSame([$file], $paths);
        $this->assertStringStartsWith('diff --git a/project/src/Résumé.php b/project/src/Résumé.php', $diff);
        $this->assertStringEndsWith("+new  \n", $diff);
        $this->assertEquals(
            [$file => [ChangedLinesRange::forLine(2), ChangedLinesRange::forLine(4)]],
            $savedRanges,
        );
        $this->assertEquals($liveRanges, $savedRanges);
    }

    #[WithEnvironmentVariable('GIT_DIFF_OPTS', '--unified=3')]
    public function test_a_saved_diff_resolves_sources_inside_and_outside_the_configuration_directory(): void
    {
        $project = $this->tmp . '/project';
        $local = $project . '/src/Local.php';
        $shared = $this->tmp . '/shared/Shared.php';

        FS::dumpFile($local, "before\n");
        FS::dumpFile($shared, "before\n");
        self::initializeGitRepository($this->tmp);
        self::commitGitChanges($this->tmp, 'baseline');

        self::runGit($this->tmp, ['config', 'diff.relative', 'true']);

        FS::dumpFile($local, "after\n");
        FS::dumpFile($shared, "before\nafter\n");

        $directories = [$project . '/src', $this->tmp . '/shared'];
        $diff = $this->git->getDiff('M', 'HEAD', $directories, $project);
        $savedRanges = ChangedLinesParser::parseDiffFile($diff, $this->tmp);
        $liveRanges = $this->git->getChangedLinesRangesByFilePaths('M', 'HEAD', $directories, $project);

        $this->assertStringContainsString('diff --git a/shared/Shared.php b/shared/Shared.php', $diff);
        $this->assertEquals(
            [
                $local => [ChangedLinesRange::forLine(1)],
                $shared => [ChangedLinesRange::forLine(2)],
            ],
            $savedRanges,
        );
        $this->assertEquals($liveRanges, $savedRanges);
    }

    #[RequiresOperatingSystem('Linux|Darwin')]
    public function test_it_preserves_whitespace_and_quotes_in_git_paths(): void
    {
        $repository = $this->tmp . '/repository ';
        $file = $repository . "/src/A\"B\tC\nD.php";
        FS::dumpFile($file, 'before');
        self::initializeGitRepository($repository);
        self::commitGitChanges($repository, 'baseline');

        FS::dumpFile($file, 'after');
        chdir($repository . '/src');

        $this->assertSame($repository, $this->git->getProjectDirectory());
        $this->assertSame([$file], $this->git->getChangedFilePaths('M', 'HEAD', ['src'], $repository));
    }

    public function test_it_treats_an_option_like_base_as_a_reference(): void
    {
        $this->assertSame('--octopus', $this->git->getBaseReference('--octopus'));
    }

    public function test_it_gets_changed_files_from_a_source_directory_outside_the_working_directory(): void
    {
        $projectDirectory = $this->tmp . '/project';

        FS::dumpFile($projectDirectory . '/src/SourceClass.php', 'before');
        FS::dumpFile($this->tmp . '/shared/SharedClass.php', 'before');

        self::initializeGitRepository($this->tmp);
        self::commitGitChanges($this->tmp, 'baseline');

        FS::dumpFile($projectDirectory . '/src/SourceClass.php', 'after');
        FS::dumpFile($this->tmp . '/shared/SharedClass.php', 'after');

        $expected = [
            $projectDirectory . '/src/SourceClass.php',
            $this->tmp . '/shared/SharedClass.php',
        ];

        $actual = $this->git->getChangedFilePaths(
            'M',
            'HEAD',
            [$projectDirectory . '/src', $this->tmp . '/shared'],
            $projectDirectory,
        );

        $this->assertSame($expected, $actual);
    }

    public function test_it_fails_to_get_changed_files_outside_a_git_repository(): void
    {
        $workingDirectory = $this->tmp;
        Assert::stringNotEmpty(
            $workingDirectory,
            'The temporary fixture directory must be initialized before running Git.',
        );

        $this->expectExceptionObject(
            new GitDiffFailed(
                sprintf(
                    'Could not compute the Git diff against "HEAD" in "%s".',
                    $workingDirectory,
                ),
            ),
        );

        $this->git->getChangedFilePaths(
            'AM',
            'HEAD',
            ['src'],
            $workingDirectory,
        );
    }

    public function test_it_reports_a_git_diff_failure_when_the_base_is_invalid_for_changed_files(): void
    {
        $badCommitReference = self::BAD_COMMIT_REFERENCE;

        $this->expectExceptionObject(
            new GitDiffFailed(
                sprintf(
                    'Could not compute the Git diff against "%s"',
                    $badCommitReference,
                ),
            ),
        );

        $this->git->getChangedFilePaths(
            'AM',
            // This cannot be a correct revision.
            $badCommitReference,
            ['src'],
            $this->getWorkingDirectory(),
        );
    }

    public function test_it_get_the_changed_lines(): void
    {
        $this->skipIfCommitReferenceIsNotAvailable();

        $actual = $this->git->getChangedLinesRangesByFilePaths(
            'AM',
            self::COMMIT_REFERENCE,
            ['src', 'tests'],
            $this->getWorkingDirectory(),
        );

        $this->assertArrayHasKey($this->cwd . '/src/Git/Git.php', $actual);
        $this->assertArrayHasKey($this->cwd . '/tests/phpunit/Git/CommandLineGitTest.php', $actual);
    }

    public function test_it_get_the_changed_lines_excluding_the_files_that_are_not_part_of_the_source_directories(): void
    {
        $this->skipIfCommitReferenceIsNotAvailable();

        $actual = $this->git->getChangedLinesRangesByFilePaths(
            'AM',
            self::COMMIT_REFERENCE,
            ['src'],
            $this->getWorkingDirectory(),
        );

        $this->assertArrayHasKey($this->cwd . '/src/Git/Git.php', $actual);
        $this->assertArrayNotHasKey($this->cwd . '/tests/phpunit/Git/CommandLineGitTest.php', $actual);
    }

    public function test_it_reports_a_git_diff_failure_when_the_base_is_invalid_for_changed_lines(): void
    {
        $badCommitReference = self::BAD_COMMIT_REFERENCE;

        $this->expectExceptionObject(
            new GitDiffFailed(
                sprintf(
                    'Could not compute the Git diff against "%s"',
                    $badCommitReference,
                ),
            ),
        );

        $this->git->getChangedLinesRangesByFilePaths(
            'AM',
            $badCommitReference,
            ['src'],
            $this->getWorkingDirectory(),
        );
    }

    public function test_it_can_get_this_project_default_git_base(): void
    {
        $actual = $this->git->getDefaultBase();

        $this->assertContains($actual, [
            'origin/master',
            'refs/remotes/origin/master',
        ]);
    }

    public function test_it_can_refine_the_base_used(): void
    {
        $originalBase = $this->git->getDefaultBase();

        if (!self::checkIfCommitReferenceExists($originalBase)) {
            $this->markTestSkipped('Default Git base not found. It may need to be fetched.');
        }

        $refinedBase = $this->git->getBaseReference($originalBase);

        $this->assertNotSame($originalBase, $refinedBase);
    }

    public function test_it_gets_the_project_directory(): void
    {
        $projectDirectory = $this->git->getProjectDirectory();

        $this->assertNotSame('', $projectDirectory);
    }

    public function test_it_cannot_the_project_directory_when_there_is_not_git_project(): void
    {
        chdir($this->tmp);

        $this->expectException(NoGitProjectFound::class);

        $this->git->getProjectDirectory();
    }

    /** @return non-empty-string */
    private function getWorkingDirectory(): string
    {
        Assert::stringNotEmpty($this->cwd);

        return $this->cwd;
    }

    private function skipIfCommitReferenceIsNotAvailable(): void
    {
        self::$commitReferenceExists ??= self::checkIfCommitReferenceExists(self::COMMIT_REFERENCE);

        if (!self::$commitReferenceExists) {
            $this->markTestSkipped('Commit reference not found. It may require more history.');
        }
    }

    private static function checkIfCommitReferenceExists(string $reference): bool
    {
        try {
            self::runGit(
                '.',
                [
                    'cat-file',
                    '-e',
                    $reference,
                ],
            );

            return true;
        } catch (ProcessFailedException) {
            return false;
        }
    }
}
