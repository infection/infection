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

namespace Infection\Tests\Configuration;

use Infection\Configuration\GitDiffRootResolver;
use Infection\Configuration\ProjectDirectoryProvider\ProjectDirectoryProvider;
use Infection\FileSystem\InMemoryFileSystem;
use Infection\Tests\Configuration\ProjectDirectoryProvider\FixedProjectDirectoryProvider;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\Test\TestLogger;

#[CoversClass(GitDiffRootResolver::class)]
final class GitDiffRootResolverTest extends TestCase
{
    /**
     * @param non-empty-string|null $gitDirectory
     * @param non-empty-string|null $workingDirectory
     */
    #[DataProvider('rootProvider')]
    public function test_it_resolves_the_git_diff_root(
        ?string $root,
        ?string $gitDirectory,
        ?string $workingDirectory,
        string $expectedRoot,
        string $expectedNotice,
    ): void {
        $logger = new TestLogger();

        $resolver = $this->createResolver(
            $root,
            $gitDirectory,
            $workingDirectory,
            $logger,
        );

        $actual = $resolver->resolve($root);

        $this->assertSame($expectedRoot, $actual);
        $this->assertTrue($logger->hasNotice($expectedNotice));
    }

    public static function rootProvider(): iterable
    {
        yield 'repository subdirectory' => [
            'root' => null,
            'gitDirectory' => '/repository',
            'workingDirectory' => '/repository/backend',
            'expectedRoot' => '/repository',
            'expectedNotice' => 'Using the Git repository root.',
        ];

        yield 'Git unavailable' => [
            'root' => null,
            'gitDirectory' => null,
            'workingDirectory' => '/repository/backend',
            'expectedRoot' => '/repository/backend',
            'expectedNotice' => 'Using the current working directory.',
        ];

        yield 'relative root' => [
            'root' => '..',
            'gitDirectory' => null,
            'workingDirectory' => '/repository/backend',
            'expectedRoot' => '/repository',
            'expectedNotice' => 'Using the explicitly specified Git diff root.',
        ];

        yield 'absolute root without a working directory' => [
            'root' => '/repository',
            'gitDirectory' => null,
            'workingDirectory' => null,
            'expectedRoot' => '/repository',
            'expectedNotice' => 'Using the explicitly specified Git diff root.',
        ];
    }

    /**
     * @param non-empty-string|null $workingDirectory
     */
    #[DataProvider('invalidRootProvider')]
    public function test_it_rejects_an_invalid_root(
        ?string $root,
        ?string $workingDirectory,
        string $expectedMessage,
    ): void {
        $resolver = $this->createResolver(
            $root,
            null,
            $workingDirectory,
            new TestLogger(),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $resolver->resolve($root);
    }

    public static function invalidRootProvider(): iterable
    {
        yield 'empty' => [
            'root' => '',
            'workingDirectory' => '/repository/backend',
            'expectedMessage' => 'The Git diff root cannot be blank.',
        ];

        yield 'whitespace' => [
            'root' => '   ',
            'workingDirectory' => '/repository/backend',
            'expectedMessage' => 'The Git diff root cannot be blank.',
        ];

        yield 'missing directory' => [
            'root' => 'missing',
            'workingDirectory' => '/repository/backend',
            'expectedMessage' => 'Expected the Git diff root to be a readable directory',
        ];

        yield 'regular file' => [
            'root' => 'infection.json5',
            'workingDirectory' => '/repository/backend',
            'expectedMessage' => 'Expected the Git diff root to be a readable directory',
        ];

        yield 'no repository or working directory' => [
            'root' => null,
            'workingDirectory' => null,
            'expectedMessage' => 'Cannot resolve the Git diff root without a working directory.',
        ];
    }

    /**
     * @param non-empty-string|null $gitDirectory
     * @param non-empty-string|null $workingDirectory
     */
    private function createResolver(
        ?string $root,
        ?string $gitDirectory,
        ?string $workingDirectory,
        TestLogger $logger,
    ): GitDiffRootResolver {
        $fileSystem = new InMemoryFileSystem();
        $fileSystem->dumpFile('/repository/backend/infection.json5', '{}');

        return new GitDiffRootResolver(
            $root === null
                ? new FixedProjectDirectoryProvider($gitDirectory)
                : $this->createFakeDirectoryProvider(),
            new FixedProjectDirectoryProvider($workingDirectory),
            $fileSystem,
            $logger,
        );
    }

    private function createFakeDirectoryProvider(): ProjectDirectoryProvider
    {
        $provider = $this->createMock(ProjectDirectoryProvider::class);
        $provider
            ->expects($this->never())
            ->method('provide')
        ;

        return $provider;
    }
}
