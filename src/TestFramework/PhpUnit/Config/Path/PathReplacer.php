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

use const DIRECTORY_SEPARATOR;
use DOMNameSpaceNode;
use DOMNode;
use function is_file;
use Safe\Exceptions\StreamException;
use function Safe\preg_match;
use function Safe\stream_resolve_include_path;
use function str_contains;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;
use Webmozart\Assert\Assert;

/**
 * @internal
 */
final readonly class PathReplacer
{
    private const int WINDOWS_DRIVE_PREFIX_LENGTH = 3;

    public function __construct(
        private string $phpUnitConfigDir,
        private string $directorySeparator = DIRECTORY_SEPARATOR,
    ) {
    }

    /**
     * @param bool $useIncludePath Only PHPUnit 9 searches PHP's include_path when it cannot find
     *                             an extension or listener's file relative to the configuration directory.
     */
    public function replaceInNode(DOMNameSpaceNode|DOMNode $domElement, bool $useIncludePath = false): void
    {
        Assert::isInstanceOf($domElement, DOMNode::class, 'Expected a path node, got an XML namespace.');

        $domElement->textContent = $this->toAbsolutePath(
            (string) $domElement->nodeValue,
            $useIncludePath,
        );
    }

    /**
     * Adapted from PHPUnit 13.3.0, Copyright (c) 2001-2026, Sebastian Bergmann (BSD 3-Clause).
     * https://github.com/sebastianbergmann/phpunit/blob/13.3.0/src/TextUI/Configuration/Xml/Loader.php#L285-L312
     *
     * Preserve path segments because PHPUnit compares explicit test file paths as strings.
     */
    private function toAbsolutePath(string $path, bool $useIncludePath): string
    {
        $path = trim($path);

        if (str_starts_with($path, '/')) {
            return $path;
        }

        // Infection specific: use the same separator for Windows detection and path construction.
        if (
            $this->directorySeparator === '\\'
            && $path !== ''
            && (
                $path[0] === '\\'
                || (
                    strlen($path) >= self::WINDOWS_DRIVE_PREFIX_LENGTH
                    && preg_match('#^[A-Z]:[/\\\]#i', substr($path, 0, self::WINDOWS_DRIVE_PREFIX_LENGTH)) === 1
                )
            )
        ) {
            return $path;
        }

        if (str_contains($path, '://')) {
            return $path;
        }

        $file = $this->phpUnitConfigDir . $this->directorySeparator . $path;

        // Infection specific: retain the PHPUnit 9 fallback for extensions and listeners.
        if ($useIncludePath && !is_file($file)) {
            return self::findInIncludePath($path) ?? $file;
        }

        return $file;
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
