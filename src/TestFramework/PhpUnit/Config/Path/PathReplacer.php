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

namespace Infection\TestFramework\PhpUnit\Config\Path;

use DOMNameSpaceNode;
use DOMNode;
use function is_file;
use function ltrim;
use Safe\Exceptions\StreamException;
use function Safe\stream_resolve_include_path;
use function sprintf;
use function str_replace;
use Symfony\Component\Filesystem\Filesystem;
use function trim;

/**
 * @internal
 */
final readonly class PathReplacer
{
    public function __construct(
        private Filesystem $filesystem,
        private string $phpUnitConfigDir = '',
    ) {
    }

    /**
     * @param bool $useIncludePath Only PHPUnit 9 searches PHP's include_path when it cannot find
     *                             an extension or listener's file relative to the configuration directory.
     */
    public function replaceInNode(DOMNameSpaceNode|DOMNode $domElement, bool $useIncludePath = false): void
    {
        $path = trim((string) $domElement->nodeValue);

        if (!$this->filesystem->isAbsolutePath($path)) {
            $newPath = sprintf(
                '%s/%s',
                $this->phpUnitConfigDir,
                ltrim($path, '\/'),
            );

            // remove all occurrences of "/./". realpath can't be used because of glob patterns
            $newPath = str_replace('/./', '/', $newPath);

            if ($useIncludePath && !is_file($newPath)) {
                $newPath = self::findInIncludePath($path) ?? $newPath;
            }

            $domElement->nodeValue = $newPath;
        }
    }

    private static function findInIncludePath(string $path): ?string
    {
        try {
            return stream_resolve_include_path($path);
        } catch (StreamException) {
            return null;
        }
    }
}
