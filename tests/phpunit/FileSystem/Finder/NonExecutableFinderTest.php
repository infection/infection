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

namespace Infection\Tests\FileSystem\Finder;

use Infection\FileSystem\Finder\NonExecutableFinder;
use Infection\Tests\FileSystem\FileSystemTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use function Safe\file_put_contents;
use function Safe\mkdir;
use function Safe\putenv;

#[Group('integration')]
#[CoversClass(NonExecutableFinder::class)]
#[WithEnvironmentVariable('PATH', '')]
#[WithEnvironmentVariable('Path', '')]
final class NonExecutableFinderTest extends FileSystemTestCase
{
    public function test_it_finds_a_non_executable_file(): void
    {
        $expected = $this->tmp . '/composer';
        file_put_contents($expected, '');

        $this->usePath($this->tmp);

        $actual = (new NonExecutableFinder())->searchNonExecutables(['composer']);

        $this->assertSame($expected, $actual);
    }

    public function test_it_skips_a_directory_and_keeps_searching(): void
    {
        mkdir($this->tmp . '/composer');
        $expected = $this->tmp . '/composer.phar';
        file_put_contents($expected, '');

        $this->usePath($this->tmp);

        $actual = (new NonExecutableFinder())->searchNonExecutables(['composer', 'composer.phar']);

        $this->assertSame($expected, $actual);
    }

    private function usePath(string $path): void
    {
        putenv('PATH=' . $path);
        putenv('Path=' . $path);
    }
}
