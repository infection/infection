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

namespace Infection\Configuration;

use Infection\Configuration\ProjectDirectoryProvider\ProjectDirectoryProvider;
use Infection\FileSystem\FileSystem;
use Psr\Log\LoggerInterface;
use function sprintf;
use Symfony\Component\Filesystem\Path;
use function trim;
use Webmozart\Assert\Assert;

/**
 * Determines the base directory for relative paths inside a Git diff.
 *
 * Unless the user specifies a directory, Infection uses the repository root
 * or falls back to the current working directory if Git cannot identify it.
 *
 * @internal
 */
final readonly class GitDiffRootResolver
{
    public function __construct(
        private ProjectDirectoryProvider $gitDirectoryProvider,
        private ProjectDirectoryProvider $workingDirectoryProvider,
        private FileSystem $fileSystem,
        private LoggerInterface $logger,
    ) {
    }

    public function resolve(?string $root): string
    {
        return $root === null
            ? $this->detectRoot()
            : $this->resolveExplicitRoot($root);
    }

    private function detectRoot(): string
    {
        $repository = $this->gitDirectoryProvider->provide();

        if ($repository !== null) {
            $this->logger->notice('Using the Git repository root.');

            return $repository;
        }

        $directory = $this->getWorkingDirectory();

        $this->logger->notice('Using the current working directory.');

        return $directory;
    }

    private function resolveExplicitRoot(string $root): string
    {
        Assert::stringNotEmpty(
            trim($root),
            'The Git diff root cannot be blank.',
        );

        $directory = Path::isAbsolute($root)
            ? $root
            : Path::join($this->getWorkingDirectory(), $root);

        Assert::true(
            $this->fileSystem->isReadableDirectory($directory),
            sprintf(
                'Expected the Git diff root to be a readable directory, got "%s".',
                $directory,
            ),
        );

        $this->logger->notice('Using the explicitly specified Git diff root.');

        return $directory;
    }

    /**
     * @return non-empty-string
     */
    private function getWorkingDirectory(): string
    {
        $directory = $this->workingDirectoryProvider->provide();

        Assert::notNull($directory, 'Cannot resolve the Git diff root without a working directory.');

        return $directory;
    }
}
