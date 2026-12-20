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

namespace Infection\Git;

use function array_values;
use function explode;
use Infection\Differ\ChangedLinesParser;
use Infection\FileSystem\Paths;
use Infection\Framework\Str;
use Infection\Git\Throwable\GitDiffFailed;
use Infection\Git\Throwable\NoGitProjectFound;
use Infection\Source\Exception\NoSourceFound;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use Override;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use function sprintf;
use Symfony\Component\Process\Exception\ExceptionInterface as ProcessException;
use Symfony\Component\Process\Process;
use Webmozart\Assert\Assert;

/**
 * @internal
 *
 * Implementation of the Git contract leveraging the git binary via processes.
 */
final readonly class CommandLineGit implements Git
{
    // https://github.com/infection/infection/issues/2611
    private const string DEFAULT_SYMBOLIC_REFERENCE = 'refs/remotes/origin/HEAD';

    public function __construct(
        private ShellCommandRunner $shellCommandRunner,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    #[Override]
    public function getDefaultBase(): string
    {
        return $this->readSymbolicReference(self::DEFAULT_SYMBOLIC_REFERENCE) ?? Git::FALLBACK_BASE;
    }

    #[Override]
    public function getDiff(
        string $diffFilter,
        string $base,
        array $sourceDirectories,
        string $workingDirectory,
    ): string {
        return $this->diff(
            $diffFilter,
            $base,
            $sourceDirectories,
            $workingDirectory,
            nameOnly: false,
        );
    }

    #[Override]
    public function getChangedFilePaths(
        string $diffFilter,
        string $base,
        array $sourceDirectories,
        string $workingDirectory,
    ): array {
        $projectDirectory = $this->getDiffRoot($base, $workingDirectory);
        $diff = $this->diff(
            $diffFilter,
            $base,
            $sourceDirectories,
            $workingDirectory,
            nameOnly: true,
        );

        $lines = $diff === ''
            ? []
            : explode("\n", Str::toUnixLineEndings($diff));
        $paths = Paths::makeAbsolute($lines, $projectDirectory);

        if ($paths === []) {
            throw NoSourceFound::noFilesForGitDiff($diffFilter, $base);
        }

        return $paths;
    }

    #[Override]
    public function getChangedLinesRangesByFilePaths(
        string $diffFilter,
        string $base,
        array $sourceDirectories,
        string $workingDirectory,
    ): array {
        $projectDirectory = $this->getDiffRoot($base, $workingDirectory);
        $diff = $this->getDiff($diffFilter, $base, $sourceDirectories, $workingDirectory);
        $lines = explode("\n", Str::toUnixLineEndings($diff));
        $changedLines = ChangedLinesParser::parse($lines, $projectDirectory);

        if ($changedLines === []) {
            throw NoSourceFound::noChangedLinesForGitDiff($diffFilter, $base, $diff);
        }

        return $changedLines;
    }

    #[Override]
    public function getBaseReference(string $base): string
    {
        try {
            $reference = $this->shellCommandRunner->mustRun([
                'git',
                'merge-base',
                $base,
                'HEAD',
            ]);

            Assert::stringNotEmpty($reference);

            return $reference;
        } catch (ProcessException $exception) {
            $this->logger->info(
                sprintf(
                    'Could not find a common ancestor commit between "%1$s" and "HEAD" and fell back to the base "%1$s". This can if there is no common ancestor commit or if we are in a shallow commit.',
                    $base,
                ),
                ['exception' => $exception],
            );
        }

        return $base;
    }

    #[Override]
    public function getProjectDirectory(): string
    {
        // An error here should really not happen, so we are fine to let it
        // bubble up instead of throwing a dedicated exception or providing a
        // fallback.
        try {
            $directory = $this->shellCommandRunner->mustRun([
                'git',
                'rev-parse',
                '--show-toplevel',
            ]);
        } catch (ProcessException $exception) {
            throw NoGitProjectFound::create($exception);
        }

        Assert::stringNotEmpty($directory);

        return $directory;
    }

    /**
     * @throws GitDiffFailed
     */
    private function getDiffRoot(string $base, string $workingDirectory): string
    {
        try {
            return $this->shellCommandRunner->mustRun([
                'git',
                '-C',
                $workingDirectory,
                'rev-parse',
                '--show-toplevel',
            ]);
        } catch (ProcessException $exception) {
            throw GitDiffFailed::create($base, $workingDirectory, $exception);
        }
    }

    /**
     * @param non-empty-string[] $sourceDirectories
     *
     * @throws GitDiffFailed
     */
    private function diff(
        string $diffFilter,
        string $base,
        array $sourceDirectories,
        string $workingDirectory,
        bool $nameOnly,
    ): string {
        try {
            $options = $nameOnly
                ? ['--name-only']
                : ['--unified=0', '--src-prefix=a/', '--dst-prefix=b/'];

            $command = [
                'git',
                '-C',
                $workingDirectory,
                '--no-pager',
                'diff',
                '--no-ext-diff',
                '--no-color',
                '--no-relative',
                ...$options,
                '--diff-filter=' . $diffFilter,
                '--end-of-options',
                $base,
                '--',
                ...array_values($sourceDirectories),
            ];

            if ($nameOnly) {
                return $this->shellCommandRunner->mustRun($command);
            }

            // mustRun() trims its return value, including whitespace on the final changed line.
            $diff = '';
            $this->shellCommandRunner->mustRun(
                $command,
                static function (string $type, string $chunk) use (&$diff): void {
                    if ($type === Process::OUT) {
                        $diff .= $chunk;
                    }
                },
            );

            return $diff;
        } catch (ProcessException $exception) {
            throw GitDiffFailed::create($base, $workingDirectory, $exception);
        }
    }

    /**
     * @return non-empty-string|null
     */
    private function readSymbolicReference(string $name): ?string
    {
        // see https://www.reddit.com/r/git/comments/jbdb7j/comment/lpdk30e/
        try {
            $reference = $this->shellCommandRunner->mustRun([
                'git',
                'symbolic-ref',
                $name,
            ]);

            Assert::stringNotEmpty($reference);

            return $reference;
        } catch (ProcessException $exception) {
            $this->logger->info(
                sprintf(
                    'Could not find a symbolic reference for "%s".',
                    $name,
                ),
                ['exception' => $exception],
            );
        }

        return null;
    }
}
