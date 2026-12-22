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
use Infection\Command\Git\GitDiffCommand;
use Infection\Console\Application;
use Infection\Container\Container;
use Infection\Git\Git;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use function Safe\getcwd;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Path;

#[Group('integration')]
#[CoversClass(GitDiffCommand::class)]
final class GitDiffCommandTest extends TestCase
{
    public function test_the_help_shows_how_to_save_the_diff(): void
    {
        $command = new GitDiffCommand();

        $this->assertStringContainsString(
            'infection git:diff --base=origin/main > changes.diff',
            $command->getHelp(),
        );
    }

    /**
     * @param array<string, string> $options
     */
    #[DataProvider('diffProvider')]
    public function test_it_writes_only_the_diff_to_stdout(
        array $options,
        string $base,
        string $filter,
        string $expected,
    ): void {
        $directory = __DIR__ . DIRECTORY_SEPARATOR . 'Fixtures';
        $configuration = Path::makeRelative($directory . '/infection.json5', getcwd());

        $git = $this->createGitMock(
            $directory,
            $base,
            $filter,
            $expected,
        );

        $tester = $this->createCommandTester($git);

        $tester->execute(
            ['--configuration' => $configuration, ...$options],
            [
                'verbosity' => OutputInterface::VERBOSITY_VERBOSE,
                'capture_stderr_separately' => true,
            ],
        );

        $tester->assertCommandIsSuccessful();
        $this->assertSame($expected, $tester->getDisplay());
        $this->assertSame(
            "[notice] Using the reference \"abc123\".\n",
            $tester->getErrorOutput(normalize: true),
        );
    }

    public static function diffProvider(): iterable
    {
        yield 'default base and filter with console markup in the source' => [
            [],
            'origin/main',
            'AM',
            "diff --git a/src/Foo.php b/src/Foo.php\n@@ -0,0 +1 @@\n+<info>text</info>  \n",
        ];

        yield 'explicit base and filter with no changes' => [
            ['--base' => 'origin/feature', '--filter' => 'M'],
            'origin/feature',
            'M',
            '',
        ];
    }

    /**
     * @param non-empty-string $directory
     */
    private function createGitMock(
        string $directory,
        string $base,
        string $filter,
        string $diff,
    ): Git {
        $git = $this->createMock(Git::class);
        $git->method('getDefaultBase')->willReturn('origin/main');
        $git->method('getProjectDirectory')->willReturn($directory);
        $git
            ->expects($this->once())
            ->method('getBaseReference')
            ->with($base)
            ->willReturn('abc123')
        ;
        $git
            ->expects($this->once())
            ->method('getDiff')
            ->with(
                $filter,
                'abc123',
                [
                    Path::join($directory, 'src'),
                    Path::join($directory, 'lib'),
                ],
                $directory,
            )
            ->willReturn($diff)
        ;

        return $git;
    }

    private function createCommandTester(Git $git): CommandTester
    {
        $application = new Application(
            Container::create()->cloneWithService(Git::class, $git),
        );

        return new CommandTester($application->find('git:diff'));
    }
}
