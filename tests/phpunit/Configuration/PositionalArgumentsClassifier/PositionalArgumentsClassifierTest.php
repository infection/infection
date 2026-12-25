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

namespace Infection\Tests\Configuration\PositionalArgumentsClassifier;

use Infection\Configuration\ClassifiedPositionalArguments;
use Infection\Configuration\Entry\Source;
use Infection\Configuration\PositionalArgumentsClassifier;
use Infection\Configuration\ResolvedSource;
use Infection\Configuration\SourceSymbol\InvalidSourceSymbolSelector;
use Infection\Configuration\SourceSymbol\SourceSymbolSelector;
use Infection\Configuration\SourceSymbol\SourceSymbolSelectorParser;
use Infection\FileSystem\FileSystem;
use Infection\FileSystem\InMemoryFileSystem;
use Infection\Framework\OperatingSystem;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PositionalArgumentsClassifier::class)]
#[CoversClass(ClassifiedPositionalArguments::class)]
final class PositionalArgumentsClassifierTest extends TestCase
{
    private InMemoryFileSystem $fileSystem;

    private PositionalArgumentsClassifier $classifier;

    #[Override]
    protected function setUp(): void
    {
        $this->fileSystem = new InMemoryFileSystem();
        $this->classifier = new PositionalArgumentsClassifier($this->fileSystem, new SourceSymbolSelectorParser());
    }

    #[DataProvider('provideClassifiablePaths')]
    public function test_it_classifies_paths(Scenario $scenario): void
    {
        $this->createExistingPaths($scenario);

        $actual = $this->classifier->classify(
            $scenario->paths,
            $scenario->source,
        );

        $this->assertEquals(
            $scenario->expectedClassifiedPositionalArguments(),
            $actual,
        );
    }

    public static function provideClassifiablePaths(): iterable
    {
        $baseScenario = Scenario::empty()->withSourceDirectories(['/project/src']);

        yield 'no paths' => [$baseScenario];

        yield 'relative source and test paths use the resolved source base path' => [
            $baseScenario
                ->withSource(
                    ResolvedSource::create(
                        new Source(
                            ['src'],
                            [],
                        ),
                        '/other-project',
                    ),
                )
                ->withPaths(['src/SomeFile.php', 'tests/SomeTest.php'])
                ->withExistingFiles([
                    '/other-project/src/SomeFile.php',
                    '/other-project/tests/SomeTest.php',
                ])
                ->withExpected(
                    new ClassifiedPositionalArguments(
                        ['src/SomeFile.php'],
                        ['tests/SomeTest.php'],
                        [],
                    ),
                ),
        ];

        yield 'single source file path' => [
            $baseScenario
                ->withPaths(['src/SomeFile.php'])
                ->withExistingFiles(['/project/src/SomeFile.php'])
                ->withExpected(new ClassifiedPositionalArguments(['src/SomeFile.php'], [], [])),
        ];

        yield 'source file path with a leading dot segment' => [
            $baseScenario
                ->withPaths(['./src/SomeFile.php'])
                ->withExistingFiles(['/project/src/SomeFile.php'])
                ->withExpected(new ClassifiedPositionalArguments(['/project/src/SomeFile.php'], [], [])),
        ];

        yield 'source directory path with a leading dot segment and a trailing slash' => [
            $baseScenario
                ->withPaths(['./src/Service/'])
                ->withExistingFiles(['/project/src/Service/Mailer.php'])
                ->withExpected(new ClassifiedPositionalArguments(['/project/src/Service/'], [], [])),
        ];

        if (OperatingSystem::isWindows()) {
            yield 'source paths with Windows separators' => [
                $baseScenario
                    ->withPaths(['src\\SomeFile.php', '.\\src\\Service\\'])
                    ->withExistingFiles(['/project/src/SomeFile.php', '/project/src/Service/Mailer.php'])
                    ->withExpected(new ClassifiedPositionalArguments(['src\\SomeFile.php', '/project/src/Service/'], [], [])),
            ];
        }

        yield 'source file path outside the base path' => [
            $baseScenario
                ->withPaths(['../library/src/SomeFile.php'])
                ->withSourceDirectories(['../library/src'])
                ->withExistingFiles(['/library/src/SomeFile.php'])
                ->withExpected(new ClassifiedPositionalArguments(['/library/src/SomeFile.php'], [], [])),
        ];

        yield 'absolute source file path with dot segments' => [
            $baseScenario
                ->withPaths(['/project/./src/SomeFile.php'])
                ->withExistingFiles(['/project/src/SomeFile.php'])
                ->withExpected(new ClassifiedPositionalArguments(['/project/src/SomeFile.php'], [], [])),
        ];

        yield 'directory fragment with a leading dot segment' => [
            $baseScenario
                ->withPaths(['./Service/'])
                ->withExistingFiles(['/project/src/Service/Mailer.php'])
                ->withExpected(new ClassifiedPositionalArguments(['./Service/'], [], [])),
        ];

        yield 'absolute source directories are canonicalized before classifying paths' => [
            $baseScenario
                ->withSourceDirectories(['/project/unused/../src/'])
                ->withPaths(['src/SomeFile.php'])
                ->withExistingFiles(['/project/src/SomeFile.php'])
                ->withExpected(
                    new ClassifiedPositionalArguments(
                        ['src/SomeFile.php'],
                        [],
                        [],
                    ),
                ),
        ];

        yield 'single test file path' => [
            $baseScenario
                ->withPaths(['tests/SomeTest.php'])
                ->withExistingFiles(['/project/tests/SomeTest.php'])
                ->withExpected(new ClassifiedPositionalArguments([], ['tests/SomeTest.php'], [])),
        ];

        yield 'multiple source file paths' => [
            $baseScenario
                ->withPaths(['src/A.php', 'src/B.php'])
                ->withExistingFiles(['/project/src/A.php', '/project/src/B.php'])
                ->withExpected(new ClassifiedPositionalArguments(['src/A.php', 'src/B.php'], [], [])),
        ];

        yield 'multiple test directories without trailing slashes' => [
            $baseScenario
                ->withPaths(['tests/Unit/A', 'tests/Unit/B'])
                ->withExistingFiles(['/project/tests/Unit/A/Test.php', '/project/tests/Unit/B/Test.php'])
                ->withExpected(new ClassifiedPositionalArguments([], ['tests/Unit/A', 'tests/Unit/B'], [])),
        ];

        yield 'mixed source and test paths' => [
            $baseScenario
                ->withPaths(['src/A.php', 'tests/ATest.php'])
                ->withExistingFiles(['/project/src/A.php', '/project/tests/ATest.php'])
                ->withExpected(new ClassifiedPositionalArguments(['src/A.php'], ['tests/ATest.php'], [])),
        ];

        yield 'mixed source and test paths in reversed order' => [
            $baseScenario
                ->withPaths(['tests/ATest.php', 'src/A.php'])
                ->withExistingFiles(['/project/src/A.php', '/project/tests/ATest.php'])
                ->withExpected(new ClassifiedPositionalArguments(['src/A.php'], ['tests/ATest.php'], [])),
        ];

        yield 'multiple sources and multiple tests' => [
            $baseScenario
                ->withPaths(['src/A.php', 'tests/ATest.php', 'src/B.php', 'tests/BTest.php'])
                ->withExistingFiles(['/project/src/A.php', '/project/src/B.php', '/project/tests/ATest.php', '/project/tests/BTest.php'])
                ->withExpected(new ClassifiedPositionalArguments(['src/A.php', 'src/B.php'], ['tests/ATest.php', 'tests/BTest.php'], [])),
        ];

        // TODO this should be classified as test, because tests can live in source folders.
        yield 'path containing tests segment under configured source directory' => [
            $baseScenario
                ->withPaths(['lib/gocardless/tests/Unit/FooTest.php'])
                ->withSourceDirectories(['/project/src', '/project/lib'])
                ->withExistingFiles(['/project/lib/gocardless/tests/Unit/FooTest.php'])
                ->withExpected(new ClassifiedPositionalArguments(['lib/gocardless/tests/Unit/FooTest.php'], [], [])),
        ];

        yield 'capitalized Tests file path' => [
            $baseScenario
                ->withPaths(['Tests/Unit/FooTest.php'])
                ->withExistingFiles(['/project/Tests/Unit/FooTest.php'])
                ->withExpected(new ClassifiedPositionalArguments([], ['Tests/Unit/FooTest.php'], [])),
        ];

        yield 'capitalized Tests root directory' => [
            $baseScenario
                ->withPaths(['Tests/'])
                ->withExistingFiles(['/project/Tests/Unit/FooTest.php'])
                ->withExpected(new ClassifiedPositionalArguments([], ['Tests/'], [])),
        ];

        yield 'capitalized Tests root directory without slash' => [
            $baseScenario
                ->withPaths(['Tests'])
                ->withExistingFiles(['/project/Tests/Unit/FooTest.php'])
                ->withExpected(new ClassifiedPositionalArguments([], ['Tests'], [])),
        ];

        yield 'non-tests word fragment inside source directory' => [
            $baseScenario
                ->withPaths(['src/contest/Foo.php'])
                ->withExistingFiles(['/project/src/contest/Foo.php'])
                ->withExpected(new ClassifiedPositionalArguments(['src/contest/Foo.php'], [], [])),
        ];

        yield 'bare source filter with existing bare test filename' => [
            $baseScenario
                ->withPaths(['Plus.php', 'PlusTest.php'])
                ->withExistingFiles(['/project/PlusTest.php'])
                ->withExpected(new ClassifiedPositionalArguments(['Plus.php'], ['PlusTest.php'], [])),
        ];

        yield 'multiple configured source directories' => [
            $baseScenario
                ->withPaths(['lib/B.php', 'tests/CTest.php'])
                ->withSourceDirectories(['/project/src', '/project/lib'])
                ->withExistingFiles(['/project/lib/B.php', '/project/tests/CTest.php'])
                ->withExpected(new ClassifiedPositionalArguments(['lib/B.php'], ['tests/CTest.php'], [])),
        ];

        yield 'no configured source directories routes existing paths to test' => [
            $baseScenario
                ->withPaths(['src/SomeFile.php'])
                ->withSourceDirectories([])
                ->withExistingFiles(['/project/src/SomeFile.php'])
                ->withExpected(new ClassifiedPositionalArguments([], ['src/SomeFile.php'], [])),
        ];

        yield 'singular test directory file path' => [
            $baseScenario
                ->withPaths(['test/Foo.php'])
                ->withExistingFiles(['/project/test/Foo.php'])
                ->withExpected(new ClassifiedPositionalArguments([], ['test/Foo.php'], [])),
        ];

        yield 'existing source directory path' => [
            $baseScenario
                ->withPaths(['src/SubTree'])
                ->withExistingFiles(['/project/src/SubTree/File.php'])
                ->withExpected(new ClassifiedPositionalArguments(['src/SubTree'], [], [])),
        ];

        yield 'existing path outside source directories' => [
            $baseScenario
                ->withPaths(['integration/SomeFolder'])
                ->withExistingFiles(['/project/integration/SomeFolder/File.php'])
                ->withExpected(new ClassifiedPositionalArguments([], ['integration/SomeFolder'], [])),
        ];

        yield 'short class selector' => [
            $baseScenario
                ->withPaths(['Plus_'])
                ->withExpected(
                    new ClassifiedPositionalArguments(
                        ['Plus_'],
                        [],
                        [new SourceSymbolSelector('Plus_')],
                    ),
                ),
        ];

        yield 'trailing slash forces a partial path filter' => [
            $baseScenario
                ->withPaths(['Differ/'])
                ->withExpected(new ClassifiedPositionalArguments(
                    ['Differ/'],
                    [],
                    [],
                )),
        ];

        yield 'trailing slash on an existing directory outside sources selects tests' => [
            $baseScenario
                ->withPaths(['Differ/'])
                ->withExistingFiles(['/project/Differ/DifferTest.php'])
                ->withExpected(new ClassifiedPositionalArguments(
                    [],
                    ['Differ/'],
                    [],
                )),
        ];

        yield 'trailing slash on an existing configured source directory selects sources' => [
            $baseScenario
                ->withPaths(['Differ/'])
                ->withSourceDirectories(['/project/Differ'])
                ->withExistingFiles(['/project/Differ/Differ.php'])
                ->withExpected(
                    new ClassifiedPositionalArguments(
                        ['Differ/'],
                        [],
                        [],
                    )),
        ];

        yield 'trailing backslash selects a namespace prefix' => [
            $baseScenario
                ->withPaths(['Differ\\'])
                ->withExpected(new ClassifiedPositionalArguments(
                    [],
                    [],
                    [
                        new SourceSymbolSelector('Differ\\'),
                    ],
                ),
                ),
        ];

        yield 'leading backslash selects only the global class' => [
            $baseScenario
                ->withPaths(['\Differ'])
                ->withExpected(new ClassifiedPositionalArguments(
                    [],
                    [],
                    [new SourceSymbolSelector('\Differ')],
                )),
        ];

        yield 'existing directory still takes precedence over a short class' => [
            $baseScenario
                ->withPaths(['Differ'])
                ->withSourceDirectories(['/project/Differ'])
                ->withExistingFiles(['/project/Differ/File.php'])
                ->withExpected(new ClassifiedPositionalArguments(
                    ['Differ'],
                    [],
                    [],
                )),
        ];

        yield 'symbolic php source token' => [
            $baseScenario
                ->withPaths(['Plus_.php'])
                ->withExpected(new ClassifiedPositionalArguments(['Plus_.php'], [], [])),
        ];

        yield 'source directory path with trailing slash' => [
            $baseScenario
                ->withPaths(['src/Service/'])
                ->withExistingFiles(['/project/src/Service/Mailer.php'])
                ->withExpected(new ClassifiedPositionalArguments(['src/Service/'], [], [])),
        ];

        yield 'multiple symbolic source values' => [
            $baseScenario
                ->withPaths(['Mailer.php', 'Foobar.php'])
                ->withExpected(new ClassifiedPositionalArguments(['Mailer.php', 'Foobar.php'], [], [])),
        ];

        yield 'test directory path with service segment' => [
            $baseScenario
                ->withPaths(['tests/Unit/Service/'])
                ->withExistingFiles(['/project/tests/Unit/Service/MailerTest.php'])
                ->withExpected(new ClassifiedPositionalArguments([], ['tests/Unit/Service/'], [])),
        ];

        yield 'test directory unit segment' => [
            $baseScenario
                ->withPaths(['tests/Unit/'])
                ->withExistingFiles(['/project/tests/Unit/MailerTest.php'])
                ->withExpected(new ClassifiedPositionalArguments([], ['tests/Unit/'], [])),
        ];

        yield 'multiple test directories with trailing slashes' => [
            $baseScenario
                ->withPaths(['tests/Unit/', 'tests/Integration/'])
                ->withExistingFiles(['/project/tests/Unit/MailerTest.php', '/project/tests/Integration/MailerTest.php'])
                ->withExpected(new ClassifiedPositionalArguments([], ['tests/Unit/', 'tests/Integration/'], [])),
        ];

        yield 'test directory with trailing slash' => [
            $baseScenario
                ->withPaths(['tests/'])
                ->withExistingFiles(['/project/tests/Unit/MailerTest.php'])
                ->withExpected(new ClassifiedPositionalArguments([], ['tests/'], [])),
        ];

        yield 'test directory token without slash' => [
            $baseScenario
                ->withPaths(['tests'])
                ->withExistingFiles(['/project/tests/Unit/MailerTest.php'])
                ->withExpected(new ClassifiedPositionalArguments([], ['tests'], [])),
        ];

        yield 'multiple test files' => [
            $baseScenario
                ->withPaths(['tests/Unit/MailerTest.php', 'tests/Unit/FooTest.php'])
                ->withExistingFiles(['/project/tests/Unit/MailerTest.php', '/project/tests/Unit/FooTest.php'])
                ->withExpected(
                    new ClassifiedPositionalArguments([],
                        ['tests/Unit/MailerTest.php', 'tests/Unit/FooTest.php'],
                        [],
                    ),
                ),
        ];

        yield 'capitalized Tests directory with slash' => [
            $baseScenario
                ->withPaths(['Tests/Unit/'])
                ->withExistingFiles(['/project/Tests/Unit/FooTest.php'])
                ->withExpected(new ClassifiedPositionalArguments([], ['Tests/Unit/'], [])),
        ];

        yield 'source file and test folder' => [
            $baseScenario
                ->withPaths(['src/Service/Mailer.php', 'tests/Unit/Service/'])
                ->withExistingFiles(['/project/src/Service/Mailer.php', '/project/tests/Unit/Service/MailerTest.php'])
                ->withExpected(
                    new ClassifiedPositionalArguments(
                        ['src/Service/Mailer.php'],
                        ['tests/Unit/Service/'],
                        [],
                    ),
                ),
        ];

        yield 'source folder and test file' => [
            $baseScenario
                ->withPaths(['src/Service/', 'tests/Unit/Service/MailerTest.php'])
                ->withExistingFiles(['/project/src/Service/Mailer.php', '/project/tests/Unit/Service/MailerTest.php'])
                ->withExpected(new ClassifiedPositionalArguments(['src/Service/'], ['tests/Unit/Service/MailerTest.php'], [])),
        ];

        yield 'source folder and test folder' => [
            $baseScenario
                ->withPaths(['src/Service/', 'tests/Unit/Service/'])
                ->withExistingFiles(['/project/src/Service/Mailer.php', '/project/tests/Unit/Service/MailerTest.php'])
                ->withExpected(new ClassifiedPositionalArguments(['src/Service/'], ['tests/Unit/Service/'], [])),
        ];

        yield 'symbolic php source and test folder' => [
            $baseScenario
                ->withPaths(['Mailer.php', 'tests/Unit/Service/'])
                ->withExistingFiles(['/project/tests/Unit/Service/MailerTest.php'])
                ->withExpected(new ClassifiedPositionalArguments(['Mailer.php'], ['tests/Unit/Service/'], [])),
        ];

        yield 'short class selector and test folder' => [
            $baseScenario
                ->withPaths(['Mailer', 'tests/Unit/Service/'])
                ->withExistingFiles(['/project/tests/Unit/Service/MailerTest.php'])
                ->withExpected(
                    new ClassifiedPositionalArguments(
                        ['Mailer'], ['tests/Unit/Service/'],
                        [new SourceSymbolSelector('Mailer')],
                    ),
                ),
        ];

        yield 'multiple short class selectors and test folder' => [
            $baseScenario
                ->withPaths(['Mailer', 'Plus_', 'tests/Unit/Service/'])
                ->withExistingFiles(['/project/tests/Unit/Service/MailerTest.php'])
                ->withExpected(
                    new ClassifiedPositionalArguments(
                        ['Mailer', 'Plus_'],
                        ['tests/Unit/Service/'],
                        [
                            new SourceSymbolSelector('Mailer'),
                            new SourceSymbolSelector('Plus_'),
                        ],
                    ),
                ),
        ];

        yield 'test folder and symbolic php source in reversed order' => [
            $baseScenario
                ->withPaths(['tests/Unit/Service/', 'Mailer.php'])
                ->withExistingFiles(['/project/tests/Unit/Service/MailerTest.php'])
                ->withExpected(new ClassifiedPositionalArguments(['Mailer.php'], ['tests/Unit/Service/'], [])),
        ];

        yield 'test folder and short class selector in reversed order' => [
            $baseScenario
                ->withPaths(['tests/Unit/Service/', 'Mailer'])
                ->withExistingFiles(['/project/tests/Unit/Service/MailerTest.php'])
                ->withExpected(
                    new ClassifiedPositionalArguments(
                        ['Mailer'], ['tests/Unit/Service/'],
                        [new SourceSymbolSelector('Mailer')],
                    ),
                ),
        ];

        yield 'test folder and multiple short class selectors in reversed order' => [
            $baseScenario
                ->withPaths(['tests/Unit/Service/', 'Mailer', 'Plus_'])
                ->withExistingFiles(['/project/tests/Unit/Service/MailerTest.php'])
                ->withExpected(
                    new ClassifiedPositionalArguments(['Mailer', 'Plus_'], ['tests/Unit/Service/'], [
                        new SourceSymbolSelector('Mailer'),
                        new SourceSymbolSelector('Plus_'),
                    ]),
                ),
        ];

        yield 'multiple source files and multiple test directories' => [
            $baseScenario
                ->withPaths(['src/Service/Mailer.php', 'src/Entity/Foobar.php', 'tests/Unit/Service/', 'tests/Integration/'])
                ->withExistingFiles(['/project/src/Service/Mailer.php', '/project/src/Entity/Foobar.php', '/project/tests/Unit/Service/MailerTest.php', '/project/tests/Integration/MailerTest.php'])
                ->withExpected(
                    new ClassifiedPositionalArguments(
                        ['src/Service/Mailer.php', 'src/Entity/Foobar.php'],
                        ['tests/Unit/Service/', 'tests/Integration/'],
                        [],
                    ),
                ),
        ];

        yield 'source selector and function names with a test path' => [
            $baseScenario
                ->withPaths([
                    'App\Service\Mailer::send::32',
                    'calculateInvoiceTotal',
                    'App\Billing\calculateInvoiceTotal',
                    '\calculateInvoiceTotal',
                    '\App\Billing\calculateInvoiceTotal',
                    'tests/Unit/MailerTest.php',
                ])
                ->withExistingFiles(['/project/tests/Unit/MailerTest.php'])
                ->withExpected(
                    new ClassifiedPositionalArguments(
                        ['calculateInvoiceTotal'],
                        ['tests/Unit/MailerTest.php'],
                        [
                            new SourceSymbolSelector('App\Service\Mailer', 'send', 32),
                            new SourceSymbolSelector('calculateInvoiceTotal'),
                            new SourceSymbolSelector('App\Billing\calculateInvoiceTotal'),
                            new SourceSymbolSelector('\calculateInvoiceTotal'),
                            new SourceSymbolSelector('\App\Billing\calculateInvoiceTotal'),
                        ],
                    ),
                ),
        ];
    }

    public function test_it_resolves_source_paths_inside_a_symlinked_source_directory(): void
    {
        $fileSystem = $this->createStub(FileSystem::class);
        $fileSystem->method('isReadableFile')->willReturn(true);
        $fileSystem->method('realPath')->willReturn('/project/real-src/SomeFile.php');

        $classifier = new PositionalArgumentsClassifier($fileSystem, new SourceSymbolSelectorParser());

        $actual = $classifier->classify(
            ['src/SomeFile.php'],
            ResolvedSource::create(new Source(['src']), '/project'),
        );

        $this->assertSame(['/project/real-src/SomeFile.php'], $actual->sourcePaths);
    }

    public function test_it_keeps_the_parent_directory_segments_after_a_symlink(): void
    {
        $fileSystem = $this->createStub(FileSystem::class);
        $fileSystem->method('isReadableFile')->willReturnMap([['/project/src/link/../SomeFile.php', true]]);
        $fileSystem->method('realPath')->willReturnMap([['/project/src/link/../SomeFile.php', '/project/src/pkg/SomeFile.php']]);

        $classifier = new PositionalArgumentsClassifier($fileSystem, new SourceSymbolSelectorParser());

        $actual = $classifier->classify(
            ['src/link/../SomeFile.php'],
            ResolvedSource::create(new Source(['src']), '/project'),
        );

        $this->assertSame(['/project/src/pkg/SomeFile.php'], $actual->sourcePaths);
    }

    #[DataProvider('provideInvalidPaths')]
    public function test_it_rejects_invalid_paths(Scenario $scenario): void
    {
        $this->createExistingPaths($scenario);

        $this->expectExceptionObject($scenario->expectedException());

        $this->classifier->classify(
            $scenario->paths,
            $scenario->source,
        );
    }

    public static function provideInvalidPaths(): iterable
    {
        $baseScenario = Scenario::empty();

        yield 'invalid bare symbol falls back to path classification' => [
            $baseScenario
                ->withPaths(['1Differ'])
                ->withExpected(
                    new InvalidArgumentException(
                        'Invalid positional argument "1Differ": expected a readable file or directory, a source path filter or a source symbol selector.',
                    ),
                ),
        ];

        yield 'lowercase bare file filter' => [
            $baseScenario
                ->withPaths(['mailer.php'])
                ->withExpected(
                    new InvalidArgumentException(
                        'Invalid positional argument "mailer.php": expected a readable file or directory, a source path filter or a source symbol selector.',
                    ),
                ),
        ];

        yield 'digit-starting bare file filter' => [
            $baseScenario
                ->withPaths(['1Foo.php'])
                ->withExpected(
                    new InvalidArgumentException(
                        'Invalid positional argument "1Foo.php": expected a readable file or directory, a source path filter or a source symbol selector.',
                    ),
                ),
        ];

        yield 'underscore-starting bare file filter' => [
            $baseScenario
                ->withPaths(['_mailer.php'])
                ->withExpected(
                    new InvalidArgumentException(
                        'Invalid positional argument "_mailer.php": expected a readable file or directory, a source path filter or a source symbol selector.',
                    ),
                ),
        ];

        yield 'bare file filter with a percent sign (sprintf message corruption)' => [
            $baseScenario
                ->withPaths(['80%.php'])
                ->withExpected(
                    new InvalidArgumentException(
                        'Invalid positional argument "80%.php": expected a readable file or directory, a source path filter or a source symbol selector.',
                    ),
                ),
        ];

        yield 'bare file filter with a conversion specification (sprintf message corruption)' => [
            $baseScenario
                ->withPaths(['80%s.php'])
                ->withExpected(
                    new InvalidArgumentException(
                        'Invalid positional argument "80%s.php": expected a readable file or directory, a source path filter or a source symbol selector.',
                    ),
                ),
        ];

        yield 'bare file filter with an escaped percent sign (sprintf message corruption)' => [
            $baseScenario
                ->withPaths(['80%%.php'])
                ->withExpected(
                    new InvalidArgumentException(
                        'Invalid positional argument "80%%.php": expected a readable file or directory, a source path filter or a source symbol selector.',
                    ),
                ),
        ];

        yield 'selector with an ambiguous single-colon line' => [
            $baseScenario
                ->withPaths(['App\Foo::method:32'])
                ->withExpected(InvalidSourceSymbolSelector::create('App\Foo::method:32')),
        ];

        yield 'invalid class with trailing marker' => [
            $baseScenario
                ->withPaths(['1Differ\\'])
                ->withExpected(InvalidSourceSymbolSelector::create('1Differ\\')),
        ];

        yield 'path-shaped argument that does not exist on disk' => [
            $baseScenario
                ->withPaths(['scr/Foo.php'])
                ->withExpected(
                    new InvalidArgumentException(
                        'Invalid positional argument "scr/Foo.php": expected a readable file or directory, a source path filter or a source symbol selector.',
                    ),
                ),
        ];

        yield 'non-existent absolute directory is not a project-relative source path' => [
            $baseScenario
                ->withSourceDirectories(['/project/src'])
                ->withPaths(['/src/Differ'])
                ->withExistingFiles(['/project/src/Differ/File.php'])
                ->withExpected(
                    new InvalidArgumentException(
                        'Invalid positional argument "/src/Differ": expected a readable file or directory, a source path filter or a source symbol selector.',
                    ),
                ),
        ];
    }

    private function createExistingPaths(Scenario $scenario): void
    {
        foreach ($scenario->existingFiles as $existingFile) {
            $this->fileSystem->dumpFile($existingFile, 'content');
        }

        foreach ($scenario->existingDirectories as $existingDirectory) {
            $this->fileSystem->mkdir($existingDirectory);
        }
    }
}
