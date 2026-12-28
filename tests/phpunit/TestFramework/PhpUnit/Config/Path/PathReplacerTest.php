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

namespace Infection\Tests\TestFramework\PhpUnit\Config\Path;

use DOMText;
use Infection\TestFramework\PhpUnit\Config\Path\PathReplacer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use function Safe\set_include_path;
use Symfony\Component\Filesystem\Path;

#[Group('integration')]
#[CoversClass(PathReplacer::class)]
final class PathReplacerTest extends TestCase
{
    #[DataProvider('pathProvider')]
    public function test_it_replaces_relative_path_with_absolute_path(
        string $originalPath,
        string $expectedPath,
        string $directorySeparator = '/',
    ): void {
        $pathReplacer = new PathReplacer('/project/config', $directorySeparator);
        $node = new DOMText($originalPath);

        $pathReplacer->replaceInNode($node);

        $this->assertSame($expectedPath, $node->data);
    }

    public static function pathProvider(): iterable
    {
        yield 'relative file' => ['autoload.php', '/project/config/autoload.php'];

        yield 'current directory' => ['.', '/project/config/.'];

        yield 'baseline in a hidden directory' => ['.phpunit/baseline.xml', '/project/config/.phpunit/baseline.xml'];

        yield 'leading dot' => ['./autoload.php', '/project/config/./autoload.php'];

        yield 'consecutive dot segments' => ['././tests', '/project/config/././tests'];

        yield 'embedded dot' => ['src/./Foo', '/project/config/src/./Foo'];

        yield 'trailing dot' => ['src/.', '/project/config/src/.'];

        yield 'repeated separator' => ['src//Foo', '/project/config/src//Foo'];

        yield 'parent directory' => ['../autoload.php', '/project/config/../autoload.php'];

        yield 'potential symlink before parent segment' => ['link/../tests', '/project/config/link/../tests'];

        yield 'glob' => ['./*Bundle', '/project/config/./*Bundle'];

        yield 'glob in sibling directory' => ['../packages/*/tests', '/project/config/../packages/*/tests'];

        yield 'surrounding whitespace' => ["\t./tests\n", '/project/config/./tests'];

        yield 'absolute file' => ['/autoload.php', '/autoload.php'];

        yield 'absolute stream URI' => ['phar://app.phar/autoload.php', 'phar://app.phar/autoload.php'];

        yield 'absolute path with whitespace' => ["\t/tests\n", '/tests'];

        yield 'single-letter stream scheme' => ['x://tests', 'x://tests'];

        yield 'leading backslash on Unix' => ['\\autoload.php', '/project/config/\\autoload.php'];

        yield 'Windows drive on Unix' => ['C:/tests', '/project/config/C:/tests'];

        yield 'relative path with a slash on Windows' => ['tests/Unit', '/project/config\\tests/Unit', '\\'];

        yield 'relative path with a backslash on Windows' => ['tests\\Unit', '/project/config\\tests\\Unit', '\\'];

        yield 'Windows root' => ['\\tests', '\\tests', '\\'];

        yield 'Windows network share' => ['\\\\server\\tests', '\\\\server\\tests', '\\'];

        yield 'Windows drive root' => ['C:\\', 'C:\\', '\\'];

        yield 'Windows drive with backslashes' => ['C:\\tests', 'C:\\tests', '\\'];

        yield 'Windows drive with slashes' => ['c:/tests', 'c:/tests', '\\'];

        yield 'Windows drive-relative path' => ['C:tests', '/project/config\\C:tests', '\\'];

        yield 'Windows drive without a path' => ['C:', '/project/config\\C:', '\\'];

        yield 'empty path on Windows' => ['', '/project/config\\', '\\'];
    }

    #[DataProvider('includePathProvider')]
    public function test_it_resolves_files_relative_to_the_configuration_before_the_include_path(
        string $file,
        bool $useIncludePath,
        string $expectedFile,
    ): void {
        $fixtures = Path::canonicalize(__DIR__ . '/../../../../Fixtures/ConfigLocator');
        $replacer = new PathReplacer($fixtures . '/XmlFile');
        $node = new DOMText($file);
        $previousIncludePath = set_include_path($fixtures . '/BothXmlAndDist');

        try {
            $replacer->replaceInNode($node, $useIncludePath);
        } finally {
            set_include_path($previousIncludePath);
        }

        $this->assertSame(
            $fixtures . '/' . $expectedFile,
            Path::normalize($node->data),
        );
    }

    public static function includePathProvider(): iterable
    {
        yield 'configuration directory takes precedence' => ['phpunit.xml', true, 'XmlFile/phpunit.xml'];

        yield 'only the include path contains the file' => ['phpunit.xml.dist', true, 'BothXmlAndDist/phpunit.xml.dist'];

        yield 'include path lookup is disabled' => ['phpunit.xml.dist', false, 'XmlFile/phpunit.xml.dist'];

        yield 'neither directory contains the file' => ['missing.php', true, 'XmlFile/missing.php'];
    }
}
