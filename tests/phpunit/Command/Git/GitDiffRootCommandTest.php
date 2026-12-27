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

use Infection\Command\Git\GitDiffRootCommand;
use Infection\Console\Application;
use Infection\Container\Container;
use Infection\Git\Git;
use Infection\Git\Throwable\NoGitProjectFound;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use PHPUnit\Framework\TestCase;
use function Safe\getcwd;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('integration')]
#[CoversClass(GitDiffRootCommand::class)]
#[WithEnvironmentVariable('GITHUB_WORKSPACE', __DIR__)]
#[WithEnvironmentVariable('CI_PROJECT_DIR', __DIR__)]
final class GitDiffRootCommandTest extends TestCase
{
    /**
     * @param array<string, string> $arguments
     * @param non-empty-string|null $repository
     */
    #[DataProvider('commandProvider')]
    public function test_it_prints_the_root_and_sends_diagnostics_to_stderr(
        array $arguments,
        ?string $repository,
        int $verbosity,
        int $expectedGitLookups,
        string $expectedStdout,
        string $expectedStderr,
    ): void {
        $tester = self::createCommandTester(
            $this->createGitMock($repository, $expectedGitLookups),
        );

        $tester->execute(
            $arguments,
            [
                'capture_stderr_separately' => true,
                'verbosity' => $verbosity,
            ],
        );

        $tester->assertCommandIsSuccessful();
        $this->assertSame($expectedStdout, $tester->getDisplay(true));
        $this->assertSame($expectedStderr, $tester->getErrorOutput(true));
    }

    public static function commandProvider(): iterable
    {
        yield 'Git repository' => [
            'arguments' => [],
            'repository' => '/project/<info>backend',
            'verbosity' => OutputInterface::VERBOSITY_NORMAL,
            'expectedGitLookups' => 1,
            'expectedStdout' => "/project/<info>backend\n",
            'expectedStderr' => '',
        ];

        yield 'Git repository in verbose mode' => [
            'arguments' => [],
            'repository' => '/project/<info>backend',
            'verbosity' => OutputInterface::VERBOSITY_VERBOSE,
            'expectedGitLookups' => 1,
            'expectedStdout' => "/project/<info>backend\n",
            'expectedStderr' => "[notice] Using the Git repository root.\n",
        ];

        yield 'Git unavailable in verbose mode' => [
            'arguments' => [],
            'repository' => null,
            'verbosity' => OutputInterface::VERBOSITY_VERBOSE,
            'expectedGitLookups' => 1,
            'expectedStdout' => getcwd() . "\n",
            'expectedStderr' => "[notice] Using the current working directory.\n",
        ];

        yield 'explicit root in verbose mode' => [
            'arguments' => ['--git-diff-root' => '.'],
            'repository' => null,
            'verbosity' => OutputInterface::VERBOSITY_VERBOSE,
            'expectedGitLookups' => 0,
            'expectedStdout' => getcwd() . "\n",
            'expectedStderr' => "[notice] Using the explicitly specified Git diff root.\n",
        ];
    }

    public function test_it_rejects_a_blank_root(): void
    {
        $git = $this->createGitMock(
            repository: null,
            expectedGitLookups: 0,
        );
        $tester = self::createCommandTester($git);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The Git diff root cannot be blank.');

        $tester->execute(['--git-diff-root' => ' ']);
    }

    /**
     * @param non-empty-string|null $repository
     */
    private function createGitMock(?string $repository, int $expectedGitLookups): Git
    {
        $git = $this->createMock(Git::class);
        $git
            ->expects($this->exactly($expectedGitLookups))
            ->method('getProjectDirectory')
            ->willReturnCallback(
                static fn (): string => $repository ?? throw NoGitProjectFound::create(null),
            )
        ;

        return $git;
    }

    private static function createCommandTester(Git $git): CommandTester
    {
        $container = Container::create()->cloneWithService(Git::class, $git);
        $application = new Application($container);

        return new CommandTester($application->get('git:diff-root'));
    }
}
