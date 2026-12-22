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

namespace Infection\Tests\Command\Option;

use Infection\Command\Option\SourceFilterOptions;
use Infection\Configuration\SourceFilter\GitDiffFileFilter;
use Infection\Configuration\SourceFilter\IncompleteGitDiffFilter;
use Infection\Configuration\SourceFilter\PlainFilter;
use Infection\Configuration\SourceFilter\PositionalArgumentsFilter;
use Infection\Console\IO;
use Infection\Git\Git;
use Infection\Tests\Logger\Console\BufferedOutputWithStdErrOutput;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function Safe\preg_replace;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use function trim;

#[CoversClass(SourceFilterOptions::class)]
final class SourceFilterOptionsTest extends TestCase
{
    /**
     * @param array<string, string|bool> $options
     * @param list<non-empty-string> $paths
     */
    #[DataProvider('filterProvider')]
    public function test_it_reads_the_source_filter(
        array $options,
        array $paths,
        GitDiffFileFilter|IncompleteGitDiffFilter|PlainFilter|PositionalArgumentsFilter|null $expectedFilter,
        string $expectedStdout,
        string $expectedStderr,
    ): void {
        $stderr = new BufferedOutput();
        $stdout = new BufferedOutputWithStdErrOutput(stderr: $stderr);
        $io = self::createIo($options, $stdout);

        $this->assertEquals($expectedFilter, SourceFilterOptions::get($io, $paths));
        $this->assertSame($expectedStdout, self::normalizeConsoleWhitespace($stdout->fetch()));
        $this->assertSame($expectedStderr, $stderr->fetch());
    }

    public static function filterProvider(): iterable
    {
        yield 'no options or paths' => [
            [],
            [],
            null,
            '',
            '',
        ];

        yield 'plain filter with two paths' => [
            ['--filter' => ' src/Foo.php, src/Bar.php '],
            [],
            new PlainFilter(['src/Foo.php', 'src/Bar.php']),
            '[WARNING] The "--filter" option is deprecated since 0.34.0 and will be removed in future versions. Use positional arguments instead: infection <filter>',
            '',
        ];

        yield 'blank plain filter' => [
            ['--filter' => '   '],
            [],
            null,
            '',
            '',
        ];

        yield 'blank plain filter and Git diff lines' => [
            ['--filter' => '   ', '--git-diff-lines' => true],
            [],
            new IncompleteGitDiffFilter(Git::DEFAULT_GIT_DIFF_FILTER, null),
            '',
            '',
        ];

        yield 'positional paths' => [
            [],
            ['src/Foo.php', 'tests/BarTest.php'],
            new PositionalArgumentsFilter(['src/Foo.php', 'tests/BarTest.php']),
            '',
            '',
        ];

        yield 'Git diff filter without a base' => [
            ['--git-diff-filter' => 'A'],
            [],
            new IncompleteGitDiffFilter('A', null),
            '',
            '',
        ];

        yield 'Git diff filter and base with surrounding whitespace' => [
            ['--git-diff-filter' => ' M ', '--git-diff-base' => ' origin/main '],
            [],
            new IncompleteGitDiffFilter('M', 'origin/main'),
            '',
            '',
        ];

        yield 'Git diff lines without a base' => [
            ['--git-diff-lines' => true],
            [],
            new IncompleteGitDiffFilter(Git::DEFAULT_GIT_DIFF_FILTER, null),
            '',
            '',
        ];

        yield 'Git diff lines with a base' => [
            ['--git-diff-lines' => true, '--git-diff-base' => 'HEAD'],
            [],
            new IncompleteGitDiffFilter(Git::DEFAULT_GIT_DIFF_FILTER, 'HEAD'),
            '',
            '',
        ];

        yield 'Git diff file path with surrounding whitespace' => [
            ['--git-diff-file' => ' changes.diff '],
            [],
            new GitDiffFileFilter('changes.diff', null),
            '',
            '',
        ];

        yield 'Git diff file and relative Git diff root' => [
            ['--git-diff-file' => 'changes.diff', '--git-diff-root' => '..'],
            [],
            new GitDiffFileFilter('changes.diff', '..'),
            '',
            '',
        ];
    }

    /**
     * @param array<string, string|bool> $options
     * @param list<non-empty-string> $paths
     */
    #[DataProvider('invalidInputProvider')]
    public function test_it_rejects_invalid_input(
        array $options,
        array $paths,
        string $expectedMessage,
    ): void {
        $io = self::createIo($options);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        SourceFilterOptions::get($io, $paths);
    }

    public static function invalidInputProvider(): iterable
    {
        yield 'blank Git diff filter' => [
            ['--git-diff-filter' => '   '],
            [],
            'Expected a non-blank value for the option "--git-diff-filter".',
        ];

        yield 'blank Git diff base' => [
            ['--git-diff-lines' => true, '--git-diff-base' => '   '],
            [],
            'Expected a non-blank value for the option "--git-diff-base".',
        ];

        yield 'Git diff base alone' => [
            ['--git-diff-base' => 'HEAD'],
            [],
            'The option "--git-diff-base" cannot be used without the option "--git-diff-lines" or "--git-diff-filter".',
        ];

        yield 'Git diff lines with the default filter explicitly supplied' => [
            ['--git-diff-lines' => true, '--git-diff-filter' => Git::DEFAULT_GIT_DIFF_FILTER],
            [],
            'The options "--git-diff-lines" and "--git-diff-filter" are mutually exclusive. Please use only one of them.',
        ];

        yield 'plain filter and Git diff filter' => [
            ['--filter' => 'src', '--git-diff-filter' => 'M'],
            [],
            'The options "--filter" and "--git-diff-filter" are mutually exclusive. Use "--filter" for regular filtering or "--git-diff-filter" for Git-based filtering.',
        ];

        yield 'plain filter and Git diff lines' => [
            ['--filter' => 'src', '--git-diff-lines' => true],
            [],
            'The options "--filter" and "--git-diff-filter" are mutually exclusive. Use "--filter" for regular filtering or "--git-diff-filter" for Git-based filtering.',
        ];

        yield 'positional path and plain filter' => [
            ['--filter' => 'src'],
            ['src/Foo.php'],
            'Cannot pass source paths as positional arguments together with the "--filter" option. Use either form, not both.',
        ];

        yield 'positional path and Git diff filter' => [
            ['--git-diff-filter' => 'M'],
            ['src/Foo.php'],
            'Cannot pass positional paths together with "--git-diff-filter" / "--git-diff-lines". Use either form, not both.',
        ];

        yield 'positional path and Git diff lines' => [
            ['--git-diff-lines' => true],
            ['src/Foo.php'],
            'Cannot pass positional paths together with "--git-diff-filter" / "--git-diff-lines". Use either form, not both.',
        ];

        yield 'Git diff root alone' => [
            ['--git-diff-root' => '..'],
            [],
            'The option "--git-diff-root" requires the option "--git-diff-file".',
        ];

        yield 'Git diff root and Git diff lines' => [
            ['--git-diff-root' => '..', '--git-diff-lines' => true],
            [],
            'The option "--git-diff-root" requires the option "--git-diff-file".',
        ];

        yield 'blank Git diff file path' => [
            ['--git-diff-file' => '   '],
            [],
            'Expected a non-blank value for the option "--git-diff-file".',
        ];

        $incompatibleFilters = 'The option "--git-diff-file" cannot be used together with source paths or the options "--filter", "--git-diff-filter", "--git-diff-lines" and "--git-diff-base".';

        yield 'Git diff file and positional source path' => [
            ['--git-diff-file' => 'changes.diff'],
            ['src/Engine.php'],
            $incompatibleFilters,
        ];

        yield 'Git diff file and plain filter' => [
            ['--git-diff-file' => 'changes.diff', '--filter' => 'src/Engine.php'],
            [],
            $incompatibleFilters,
        ];

        yield 'Git diff file and Git diff filter' => [
            ['--git-diff-file' => 'changes.diff', '--git-diff-filter' => 'AM'],
            [],
            $incompatibleFilters,
        ];

        yield 'Git diff file and Git diff lines' => [
            ['--git-diff-file' => 'changes.diff', '--git-diff-lines' => true],
            [],
            $incompatibleFilters,
        ];

        yield 'Git diff file and Git diff base' => [
            ['--git-diff-file' => 'changes.diff', '--git-diff-base' => 'master'],
            [],
            $incompatibleFilters,
        ];
    }

    /**
     * @param array<string, string|bool> $options
     */
    private static function createIo(array $options, OutputInterface $output = new NullOutput()): IO
    {
        $command = SourceFilterOptions::addOption(new Command('test'));

        return new IO(
            new ArrayInput($options, $command->getDefinition()),
            $output,
        );
    }

    private static function normalizeConsoleWhitespace(string $output): string
    {
        // Symfony pads and wraps warning blocks to fit the terminal width.
        return preg_replace('/\s+/', ' ', trim($output));
    }
}
