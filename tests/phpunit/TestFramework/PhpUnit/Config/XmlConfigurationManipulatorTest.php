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

namespace Infection\Tests\TestFramework\PhpUnit\Config;

use Closure;
use DOMDocument;
use const E_ALL;
use Exception;
use Infection\Framework\OperatingSystem;
use Infection\Framework\Str;
use Infection\TestFramework\PhpUnit\Config\InvalidPhpUnitConfiguration;
use Infection\TestFramework\PhpUnit\Config\Path\PathReplacer;
use Infection\TestFramework\PhpUnit\Config\XmlConfigurationManipulator;
use Infection\TestFramework\PhpUnit\Version\Version;
use Infection\TestFramework\XML\SafeDOMXPath;
use Infection\Tests\TestingUtility\PHPUnit\ExpectsThrowables;
use InvalidArgumentException;
use function libxml_clear_errors;
use function libxml_get_errors;
use function libxml_use_internal_errors;
use function ltrim;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use function restore_error_handler;
use function Safe\set_include_path;
use function set_error_handler;
use function sprintf;
use function str_replace;
use Symfony\Component\Filesystem\Path;

#[Group('integration')]
#[CoversClass(PathReplacer::class)]
#[CoversClass(Version::class)]
#[CoversClass(XmlConfigurationManipulator::class)]
final class XmlConfigurationManipulatorTest extends TestCase
{
    use ExpectsThrowables;

    private const string PRE_PHPUNIT_93_CONFIGURATION = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <phpunit
            backupGlobals="false"
            backupStaticAttributes="false"
            bootstrap="app/autoload2.php"
            colors="true"
            convertErrorsToExceptions="true"
            convertNoticesToExceptions="true"
            convertWarningsToExceptions="true"
            printerClass="Fake\Printer\Class"
            processIsolation="false"
            syntaxCheck="false"
        >
            <testsuites>
                <testsuite name="Application Test Suite">
                    <directory>./*Bundle</directory>
                    <exclude>./*Bundle/Fixtures</exclude>
                </testsuite>
            </testsuites>

            <filter>
                <whitelist>
                    <directory>src/</directory>
                </whitelist>
            </filter>

            <logging>
                <log type="coverage-html" target="/path/to/tmp"/>
            </logging>
        </phpunit>
        XML;

    private XmlConfigurationManipulator $configManipulator;

    #[Override]
    protected function setUp(): void
    {
        $this->configManipulator = new XmlConfigurationManipulator(
            new PathReplacer('', '/'),
            '',
        );
    }

    #[DataProvider('absolutePathsProvider')]
    public function test_it_replaces_with_absolute_paths(string $inputXml, string $expectedXml): void
    {
        // This test checks which XML nodes contain paths. PathReplacerTest covers how each path is resolved.
        $this->assertItChangesXML(
            $inputXml,
            $this->configManipulator->replaceWithAbsolutePaths(...),
            $expectedXml,
        );
    }

    public static function absolutePathsProvider(): iterable
    {
        yield 'pre-PHPUnit 9.3 configuration with glob patterns' => [
            self::PRE_PHPUNIT_93_CONFIGURATION,
            <<<'XML'
                <?xml version="1.0" encoding="UTF-8"?>
                <phpunit
                    backupGlobals="false"
                    backupStaticAttributes="false"
                    bootstrap="/app/autoload2.php"
                    colors="true"
                    convertErrorsToExceptions="true"
                    convertNoticesToExceptions="true"
                    convertWarningsToExceptions="true"
                    printerClass="Fake\Printer\Class"
                    processIsolation="false"
                    syntaxCheck="false"
                >
                    <testsuites>
                        <testsuite name="Application Test Suite">
                            <directory>/./*Bundle</directory>
                            <exclude>/./*Bundle/Fixtures</exclude>
                        </testsuite>
                    </testsuites>
                    <filter>
                        <whitelist>
                            <directory>/src/</directory>
                        </whitelist>
                    </filter>
                    <logging>
                        <log type="coverage-html" target="/path/to/tmp"/>
                    </logging>
                </phpunit>
                XML,
        ];

        yield 'ampersand in a whitelist path' => [
            <<<'XML'
                <phpunit>
                    <filter>
                        <whitelist>
                            <directory>src/A&amp;B</directory>
                        </whitelist>
                    </filter>
                </phpunit>
                XML,
            <<<'XML'
                <phpunit>
                    <filter>
                        <whitelist>
                            <directory>/src/A&amp;B</directory>
                        </whitelist>
                    </filter>
                </phpunit>
                XML,
        ];

        yield 'directory path surrounded by tabs and newlines' => [
            <<<'XML'
                <phpunit cacheTokens="true">
                    <testsuites>
                		<testsuite name="All Tests">
                			<directory suffix="UnitTest.php">
                				./Tests
                			</directory>
                		</testsuite>
                	</testsuites>
                </phpunit>
                XML,
            <<<'XML'
                <phpunit cacheTokens="true">
                  <testsuites>
                    <testsuite name="All Tests">
                      <directory suffix="UnitTest.php">/./Tests</directory>
                    </testsuite>
                  </testsuites>
                </phpunit>
                XML,
        ];

        yield 'standalone test suite with relative and absolute files' => [
            <<<'XML'
                <phpunit>
                    <testsuite name="Unit">
                        <file>tests/ExampleTest.php</file>
                        <file>/other/AnotherTest.php</file>
                    </testsuite>
                </phpunit>
                XML,
            <<<'XML'
                <phpunit>
                    <testsuite name="Unit">
                        <file>/tests/ExampleTest.php</file>
                        <file>/other/AnotherTest.php</file>
                    </testsuite>
                </phpunit>
                XML,
        ];

        yield 'standalone test suite with an exclusion' => [
            <<<'XML'
                <phpunit>
                    <testsuite name="Unit">
                        <exclude>tests/Fixtures</exclude>
                    </testsuite>
                </phpunit>
                XML,
            <<<'XML'
                <phpunit>
                    <testsuite name="Unit">
                        <exclude>/tests/Fixtures</exclude>
                    </testsuite>
                </phpunit>
                XML,
        ];

        yield 'PHPUnit 12.3 standalone test suite bootstrap' => [
            <<<'XML'
                <phpunit>
                    <testsuite name="Unit" bootstrap="tests/bootstrap.php"/>
                </phpunit>
                XML,
            <<<'XML'
                <phpunit>
                    <testsuite name="Unit" bootstrap="/tests/bootstrap.php"/>
                </phpunit>
                XML,
        ];

        yield 'PHPUnit 12.3 global and nested test suite bootstraps' => [
            <<<'XML'
                <phpunit bootstrap="vendor/autoload.php">
                    <testsuites>
                        <testsuite name="Unit" bootstrap="tests/bootstrap.php"/>
                    </testsuites>
                </phpunit>
                XML,
            <<<'XML'
                <phpunit bootstrap="/vendor/autoload.php">
                    <testsuites>
                        <testsuite name="Unit" bootstrap="/tests/bootstrap.php"/>
                    </testsuites>
                </phpunit>
                XML,
        ];

        $emptyPaths = <<<'XML'
            <phpunit>
                <testsuites>
                    <testsuite name="Unit">
                        <directory/>
                        <file/>
                        <exclude/>
                    </testsuite>
                </testsuites>
                <source>
                    <include>
                        <directory/>
                        <file/>
                    </include>
                </source>
                <php>
                    <includePath/>
                </php>
            </phpunit>
            XML;

        yield 'empty path elements remain empty' => [$emptyPaths, $emptyPaths];

        yield 'PHP include path' => [
            <<<'XML'
                <phpunit>
                    <php>
                        <includePath>lib</includePath>
                    </php>
                </phpunit>
                XML,
            <<<'XML'
                <phpunit>
                    <php>
                        <includePath>/lib</includePath>
                    </php>
                </phpunit>
                XML,
        ];

        yield 'extensions directory' => [
            <<<'XML'
                <phpunit extensionsDirectory="tools/extensions"/>
                XML,
            <<<'XML'
                <phpunit extensionsDirectory="/tools/extensions"/>
                XML,
        ];

        yield 'PHPUnit 10.4 source baseline with included and excluded paths' => [
            <<<'XML'
                <phpunit>
                    <source baseline="tests/baseline.xml">
                        <include>
                            <directory>src</directory>
                        </include>
                        <exclude>
                            <file>src/Generated.php</file>
                        </exclude>
                    </source>
                </phpunit>
                XML,
            <<<'XML'
                <phpunit>
                    <source baseline="/tests/baseline.xml">
                        <include>
                            <directory>/src</directory>
                        </include>
                        <exclude>
                            <file>/src/Generated.php</file>
                        </exclude>
                    </source>
                </phpunit>
                XML,
        ];

        yield 'PHPUnit 9 test suite loader' => [
            <<<'XML'
                <phpunit testSuiteLoaderClass="Loader" testSuiteLoaderFile="tests/Loader.php"/>
                XML,
            <<<'XML'
                <phpunit testSuiteLoaderClass="Loader" testSuiteLoaderFile="/tests/Loader.php"/>
                XML,
        ];

        $printer = <<<'XML'
            <phpunit printerClass="Printer" printerFile="tests/Printer.php"/>
            XML;

        yield 'printer paths are left for removeExistingPrinters' => [$printer, $printer];

        yield 'PHPUnit 9 extension file and constructor arguments' => [
            <<<'XML'
                <phpunit>
                    <extensions>
                        <extension class="Extension" file="tests/Extension.php">
                            <arguments>
                                <file>config.xml</file>
                                <directory>tests/Fixtures</directory>
                            </arguments>
                        </extension>
                    </extensions>
                </phpunit>
                XML,
            <<<'XML'
                <phpunit>
                    <extensions>
                        <extension class="Extension" file="/tests/Extension.php">
                            <arguments>
                                <file>/config.xml</file>
                                <directory>/tests/Fixtures</directory>
                            </arguments>
                        </extension>
                    </extensions>
                </phpunit>
                XML,
        ];

        yield 'PHPUnit 9 listener file' => [
            <<<'XML'
                <phpunit>
                    <listeners>
                        <listener class="Listener" file="tests/Listener.php"/>
                    </listeners>
                </phpunit>
                XML,
            <<<'XML'
                <phpunit>
                    <listeners>
                        <listener class="Listener" file="/tests/Listener.php"/>
                    </listeners>
                </phpunit>
                XML,
        ];

        yield 'cache directory' => [
            <<<'XML'
                <phpunit cacheDirectory="var/cache"/>
                XML,
            <<<'XML'
                <phpunit cacheDirectory="/var/cache"/>
                XML,
        ];

        yield 'PHPUnit 9 result cache file' => [
            <<<'XML'
                <phpunit cacheResultFile="var/results.cache"/>
                XML,
            <<<'XML'
                <phpunit cacheResultFile="/var/results.cache"/>
                XML,
        ];

        yield 'PHPUnit 9 coverage cache directory' => [
            <<<'XML'
                <phpunit>
                    <coverage cacheDirectory="var/coverage"/>
                </phpunit>
                XML,
            <<<'XML'
                <phpunit>
                    <coverage cacheDirectory="/var/coverage"/>
                </phpunit>
                XML,
        ];

        $reports = <<<'XML'
            <phpunit>
                <coverage>
                    <report>
                        <html outputDirectory="var/coverage"/>
                    </report>
                </coverage>
                <logging>
                    <junit outputFile="var/junit.xml"/>
                </logging>
            </phpunit>
            XML;

        yield 'report paths are left for removeExistingLoggers' => [$reports, $reports];
    }

    public function test_only_phpunit_9_extension_and_listener_files_use_the_include_path(): void
    {
        $file = __FILE__;
        $previousIncludePath = set_include_path(__DIR__);

        try {
            $this->assertItChangesXML(
                <<<'XML'
                    <phpunit bootstrap="XmlConfigurationManipulatorTest.php">
                        <extensions>
                            <extension class="Extension" file="XmlConfigurationManipulatorTest.php"/>
                        </extensions>
                        <listeners>
                            <listener class="Listener" file="XmlConfigurationManipulatorTest.php"/>
                        </listeners>
                    </phpunit>
                    XML,
                $this->configManipulator->replaceWithAbsolutePaths(...),
                <<<XML
                    <phpunit bootstrap="/XmlConfigurationManipulatorTest.php">
                        <extensions>
                            <extension class="Extension" file="{$file}"/>
                        </extensions>
                        <listeners>
                            <listener class="Listener" file="{$file}"/>
                        </listeners>
                    </phpunit>
                    XML,
            );
        } finally {
            set_include_path($previousIncludePath);
        }
    }

    #[DataProvider('existingLoggersProvider')]
    public function test_it_removes_existing_loggers(string $inputXml, string $expectedXml): void
    {
        $this->assertItChangesXML(
            $inputXml,
            $this->configManipulator->removeExistingLoggers(...),
            $expectedXml,
        );
    }

    public static function existingLoggersProvider(): iterable
    {
        yield 'pre-PHPUnit 9.3 coverage logger' => [
            self::PRE_PHPUNIT_93_CONFIGURATION,
            <<<'XML'
                <?xml version="1.0" encoding="UTF-8"?>
                <phpunit
                    backupGlobals="false"
                    backupStaticAttributes="false"
                    bootstrap="app/autoload2.php"
                    colors="true"
                    convertErrorsToExceptions="true"
                    convertNoticesToExceptions="true"
                    convertWarningsToExceptions="true"
                    printerClass="Fake\Printer\Class"
                    processIsolation="false"
                    syntaxCheck="false"
                >
                    <testsuites>
                        <testsuite name="Application Test Suite">
                            <directory>./*Bundle</directory>
                            <exclude>./*Bundle/Fixtures</exclude>
                        </testsuite>
                    </testsuites>
                    <filter>
                        <whitelist>
                            <directory>src/</directory>
                        </whitelist>
                    </filter>
                </phpunit>
                XML,
        ];

        yield 'PHPUnit 9.3 logging and coverage reports' => [
            <<<'XML_WRAP'
                <?xml version="1.0" encoding="UTF-8"?>
                <phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                         xsi:noNamespaceSchemaLocation="https://schema.phpunit.de/9.3/phpunit.xsd">

                    <coverage includeUncoveredFiles="true"
                              processUncoveredFiles="true"
                              ignoreDeprecatedCodeUnits="true"
                              disableCodeCoverageIgnore="true">
                        <include>
                            <directory suffix=".php">src</directory>
                        </include>

                        <exclude>
                            <directory suffix=".php">src/generated</directory>
                            <file>src/autoload.php</file>
                        </exclude>

                        <report>
                            <clover outputFile="clover.xml"/>
                            <crap4j outputFile="crap4j.xml" threshold="50"/>
                            <html outputDirectory="html-coverage" lowUpperBound="50" highLowerBound="90"/>
                            <php outputFile="coverage.php"/>
                            <text outputFile="coverage.txt" showUncoveredFiles="false" showOnlySummary="true"/>
                            <xml outputDirectory="xml-coverage"/>
                        </report>
                    </coverage>

                    <logging>
                        <junit outputFile="junit.xml"/>
                        <teamcity outputFile="teamcity.txt"/>
                        <testdoxHtml outputFile="testdox.html"/>
                        <testdoxText outputFile="testdox.txt"/>
                        <testdoxXml outputFile="testdox.xml"/>
                        <text outputFile="logfile.txt"/>
                    </logging>
                </phpunit>
                XML_WRAP,
            <<<'XML_WRAP'
                <?xml version="1.0" encoding="UTF-8"?>
                <phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                         xsi:noNamespaceSchemaLocation="https://schema.phpunit.de/9.3/phpunit.xsd">

                    <coverage includeUncoveredFiles="true"
                              processUncoveredFiles="true"
                              ignoreDeprecatedCodeUnits="true"
                              disableCodeCoverageIgnore="true">
                        <include>
                            <directory suffix=".php">src</directory>
                        </include>

                        <exclude>
                            <directory suffix=".php">src/generated</directory>
                            <file>src/autoload.php</file>
                        </exclude>
                    </coverage>
                </phpunit>
                XML_WRAP,
        ];

        yield 'logging without coverage' => [
            <<<'XML'
                <phpunit>
                    <logging>
                        <otr outputFile="events.xml"/>
                    </logging>
                </phpunit>
                XML,
            <<<'XML'
                <phpunit/>
                XML,
        ];

        yield 'coverage report without logging' => [
            <<<'XML'
                <phpunit>
                    <coverage>
                        <report>
                            <openclover outputFile="coverage.xml"/>
                        </report>
                    </coverage>
                </phpunit>
                XML,
            <<<'XML'
                <phpunit>
                    <coverage/>
                </phpunit>
                XML,
        ];

        $withoutLoggers = <<<'XML'
            <phpunit>
                <source>
                    <include>
                        <directory>src</directory>
                    </include>
                </source>
                <coverage includeUncoveredFiles="false"/>
            </phpunit>
            XML;

        yield 'no logging or coverage reports' => [$withoutLoggers, $withoutLoggers];
    }

    /**
     * @param list<string> $srcDirs
     * @param list<string> $filteredSourceFilesToMutate
     */
    #[DataProvider('legacyCoverageWhitelistProvider')]
    public function test_it_adds_or_updates_the_legacy_coverage_whitelist(
        string $inputXml,
        array $srcDirs,
        array $filteredSourceFilesToMutate,
        string $expectedXml,
    ): void {
        $this->assertItChangesXML(
            $inputXml,
            function (SafeDOMXPath $xPath) use ($srcDirs, $filteredSourceFilesToMutate): void {
                $this->configManipulator->addOrUpdateLegacyCoverageWhitelistNodes(
                    $xPath,
                    $srcDirs,
                    $filteredSourceFilesToMutate,
                );
            },
            $expectedXml,
        );
    }

    public static function legacyCoverageWhitelistProvider(): iterable
    {
        $withoutFilter = <<<'XML'
            <phpunit cacheTokens="true"/>
            XML;

        $srcDirs = ['src/', 'examples/'];
        $filteredFiles = ['src/File1.php', 'examples/File2.php'];

        yield 'creates a whitelist from source directories' => [
            $withoutFilter,
            $srcDirs,
            [],
            <<<'XML'
                <phpunit cacheTokens="true">
                    <filter>
                        <whitelist>
                            <directory>src/</directory>
                            <directory>examples/</directory>
                        </whitelist>
                    </filter>
                </phpunit>
                XML,
        ];

        yield 'creates a whitelist from filtered files' => [
            $withoutFilter,
            $srcDirs,
            $filteredFiles,
            <<<'XML'
                <phpunit cacheTokens="true">
                    <filter>
                        <whitelist>
                            <file>src/File1.php</file>
                            <file>examples/File2.php</file>
                        </whitelist>
                    </filter>
                </phpunit>
                XML,
        ];

        yield 'reuses an existing filter without a whitelist' => [
            <<<'XML'
                <phpunit>
                    <filter/>
                </phpunit>
                XML,
            ['src/'],
            [],
            <<<'XML'
                <phpunit>
                    <filter>
                        <whitelist>
                            <directory>src/</directory>
                        </whitelist>
                    </filter>
                </phpunit>
                XML,
        ];

        $existingWhitelist = <<<'XML'
            <phpunit>
                <filter>
                    <whitelist addUncoveredFilesFromWhitelist="false" processUncoveredFilesFromWhitelist="true">
                        <directory suffix=".php">src/</directory>
                        <file>bootstrap.php</file>
                        <exclude>
                            <directory>src/generated/</directory>
                        </exclude>
                    </whitelist>
                </filter>
            </phpunit>
            XML;

        yield 'preserves an existing whitelist without a file filter' => [
            $existingWhitelist,
            $srcDirs,
            [],
            $existingWhitelist,
        ];

        yield 'replaces existing whitelist entries with filtered files' => [
            $existingWhitelist,
            $srcDirs,
            $filteredFiles,
            <<<'XML'
                <phpunit>
                    <filter>
                        <whitelist addUncoveredFilesFromWhitelist="false" processUncoveredFilesFromWhitelist="true">
                            <file>src/File1.php</file>
                            <file>examples/File2.php</file>
                            <exclude>
                                <directory>src/generated/</directory>
                            </exclude>
                        </whitelist>
                    </filter>
                </phpunit>
                XML,
        ];

        yield 'empty whitelist' => [
            <<<'XML'
                <phpunit>
                    <filter>
                        <whitelist/>
                    </filter>
                </phpunit>
                XML,
            $srcDirs,
            [],
            <<<'XML'
                <phpunit>
                    <filter>
                        <whitelist>
                            <directory>src/</directory>
                            <directory>examples/</directory>
                        </whitelist>
                    </filter>
                </phpunit>
                XML,
        ];

        yield 'whitelist with only exclusions' => [
            <<<'XML'
                <phpunit>
                    <filter>
                        <whitelist>
                            <exclude>
                                <file>src/Excluded.php</file>
                            </exclude>
                        </whitelist>
                    </filter>
                </phpunit>
                XML,
            $srcDirs,
            [],
            <<<'XML'
                <phpunit>
                    <filter>
                        <whitelist>
                            <directory>src/</directory>
                            <directory>examples/</directory>
                            <exclude>
                                <file>src/Excluded.php</file>
                            </exclude>
                        </whitelist>
                    </filter>
                </phpunit>
                XML,
        ];

        yield 'XML entity in a source directory name' => [
            $withoutFilter,
            ['src/A&amp;B'],
            [],
            <<<'XML'
                <phpunit cacheTokens="true">
                    <filter>
                        <whitelist>
                            <directory>src/A&amp;amp;B</directory>
                        </whitelist>
                    </filter>
                </phpunit>
                XML,
        ];

        yield 'XML entity in a filtered file name' => [
            $withoutFilter,
            $srcDirs,
            ['src/A&amp;B.php'],
            <<<'XML'
                <phpunit cacheTokens="true">
                    <filter>
                        <whitelist>
                            <file>src/A&amp;amp;B.php</file>
                        </whitelist>
                    </filter>
                </phpunit>
                XML,
        ];
    }

    /**
     * @param list<string> $srcDirs
     * @param list<string> $filteredSourceFilesToMutate
     */
    #[DataProvider('coverageIncludeProvider')]
    public function test_it_adds_or_updates_the_coverage_include(
        string $inputXml,
        array $srcDirs,
        array $filteredSourceFilesToMutate,
        string $expectedXml,
    ): void {
        $this->assertItChangesXML(
            $inputXml,
            function (SafeDOMXPath $xPath) use ($srcDirs, $filteredSourceFilesToMutate): void {
                $this->configManipulator->addOrUpdateCoverageIncludeNodes(
                    $xPath,
                    $srcDirs,
                    $filteredSourceFilesToMutate,
                );
            },
            $expectedXml,
        );
    }

    public static function coverageIncludeProvider(): iterable
    {
        yield from self::includeCases('coverage');

        yield 'preserves coverage settings and reports' => [
            <<<'XML'
                <phpunit>
                    <coverage includeUncoveredFiles="false">
                        <report>
                            <clover outputFile="coverage.xml"/>
                        </report>
                    </coverage>
                </phpunit>
                XML,
            ['src/'],
            [],
            <<<'XML'
                <phpunit>
                    <coverage includeUncoveredFiles="false">
                        <report>
                            <clover outputFile="coverage.xml"/>
                        </report>
                        <include>
                            <directory>src/</directory>
                        </include>
                    </coverage>
                </phpunit>
                XML,
        ];
    }

    /**
     * @param list<string> $srcDirs
     * @param list<string> $filteredSourceFilesToMutate
     */
    #[DataProvider('sourceIncludeProvider')]
    public function test_it_adds_or_updates_the_source_include(
        string $inputXml,
        array $srcDirs,
        array $filteredSourceFilesToMutate,
        string $expectedXml,
    ): void {
        $this->assertItChangesXML(
            $inputXml,
            function (SafeDOMXPath $xPath) use ($srcDirs, $filteredSourceFilesToMutate): void {
                $this->configManipulator->addOrUpdateSourceIncludeNodes(
                    $xPath,
                    $srcDirs,
                    $filteredSourceFilesToMutate,
                );
            },
            $expectedXml,
        );
    }

    public static function sourceIncludeProvider(): iterable
    {
        yield from self::includeCases('source');

        yield 'preserves source settings and the separate coverage element' => [
            <<<'XML'
                <phpunit>
                    <source restrictWarnings="true"/>
                    <coverage includeUncoveredFiles="false"/>
                </phpunit>
                XML,
            ['src/'],
            [],
            <<<'XML'
                <phpunit>
                    <source restrictWarnings="true">
                        <include>
                            <directory>src/</directory>
                        </include>
                    </source>
                    <coverage includeUncoveredFiles="false"/>
                </phpunit>
                XML,
        ];
    }

    #[DataProvider('failOnAttributesProvider')]
    public function test_it_adds_missing_fail_on_attributes(string $version, string $inputXml, string $expectedXml): void
    {
        $this->assertItChangesXML(
            $inputXml,
            function (SafeDOMXPath $xPath) use ($version): void {
                $this->configManipulator->addFailOnAttributesIfNotSet(new Version($version), $xPath);
            },
            $expectedXml,
        );
    }

    public static function failOnAttributesProvider(): iterable
    {
        $defaults = <<<'XML'
            <phpunit/>
            XML;

        $bothEnabled = <<<'XML'
            <phpunit failOnRisky="true" failOnWarning="true"/>
            XML;

        yield 'PHPUnit 5.1 does not support failOn attributes' => ['5.1.99', $defaults, $defaults];

        yield 'PHPUnit 5.2 adds both missing attributes' => ['5.2', $defaults, $bothEnabled];

        yield 'only failOnRisky is explicitly disabled' => [
            '9.6',
            <<<'XML'
                <phpunit failOnRisky="false"/>
                XML,
            <<<'XML'
                <phpunit failOnRisky="false" failOnWarning="true"/>
                XML,
        ];

        yield 'only failOnWarning is explicitly disabled' => [
            '9.6',
            <<<'XML'
                <phpunit failOnWarning="false"/>
                XML,
            <<<'XML'
                <phpunit failOnWarning="false" failOnRisky="true"/>
                XML,
        ];

        $bothDisabled = <<<'XML'
            <phpunit failOnRisky="false" failOnWarning="false"/>
            XML;

        yield 'both explicitly disabled' => ['10.0', $bothDisabled, $bothDisabled];

        yield 'both explicitly enabled' => ['10.0', $bothEnabled, $bothEnabled];

        $mixed = <<<'XML'
            <phpunit failOnRisky="true" failOnWarning="false"/>
            XML;

        yield 'mixed explicit settings' => ['11.5', $mixed, $mixed];

        yield 'failOnAllIssues still allows both defaults to be added' => [
            '12.1',
            <<<'XML'
                <phpunit failOnAllIssues="true"/>
                XML,
            <<<'XML'
                <phpunit failOnAllIssues="true" failOnRisky="true" failOnWarning="true"/>
                XML,
        ];

        yield 'PHPUnit 13.5 preserves separate PHPUnit warning and deprecation settings' => [
            '13.5',
            <<<'XML'
                <phpunit failOnPhpunitWarning="false" failOnSelfDeprecation="true"/>
                XML,
            <<<'XML'
                <phpunit
                    failOnPhpunitWarning="false"
                    failOnSelfDeprecation="true"
                    failOnRisky="true"
                    failOnWarning="true"
                />
                XML,
        ];
    }

    #[DataProvider('stopConditionsProvider')]
    public function test_it_configures_when_to_stop_the_test_run(string $version, string $inputXml, string $expectedXml): void
    {
        $this->assertItChangesXML(
            $inputXml,
            function (SafeDOMXPath $xPath) use ($version): void {
                $this->configManipulator->setStopOnFailureOrDefect(new Version($version), $xPath);
            },
            $expectedXml,
        );
    }

    public static function stopConditionsProvider(): iterable
    {
        $defaults = <<<'XML'
            <phpunit/>
            XML;

        yield 'PHPUnit 9 defaults' => [
            '9.3',
            $defaults,
            <<<'XML'
                <phpunit stopOnFailure="true"/>
                XML,
        ];

        yield 'PHPUnit 9 stops on failures and errors even when stopOnFailure was disabled' => [
            '9.6',
            <<<'XML'
                <phpunit failOnRisky="false" failOnWarning="false" stopOnFailure="false"/>
                XML,
            <<<'XML'
                <phpunit failOnRisky="false" failOnWarning="false" stopOnFailure="true"/>
                XML,
        ];

        yield 'PHPUnit 9 fails on warnings and risky tests' => [
            '9.6',
            <<<'XML'
                <phpunit failOnRisky="true" failOnWarning="true"/>
                XML,
            <<<'XML'
                <phpunit
                    failOnRisky="true"
                    failOnWarning="true"
                    stopOnFailure="true"
                    stopOnRisky="true"
                    stopOnWarning="true"
                />
                XML,
        ];

        yield 'PHPUnit 10 defaults' => [
            '10.0',
            $defaults,
            <<<'XML'
                <phpunit stopOnFailure="true" stopOnError="true"/>
                XML,
        ];

        yield 'PHPUnit 10 fails on every defect with stopOnDefect disabled' => [
            '10.0',
            <<<'XML'
                <phpunit failOnRisky="true" failOnWarning="true" stopOnDefect="false"/>
                XML,
            <<<'XML'
                <phpunit failOnRisky="true" failOnWarning="true" stopOnDefect="true"/>
                XML,
        ];

        yield 'warnings are tolerated but risky tests fail the run' => [
            '10.5',
            <<<'XML'
                <phpunit failOnRisky="true" failOnWarning="false"/>
                XML,
            <<<'XML'
                <phpunit
                    failOnRisky="true"
                    failOnWarning="false"
                    stopOnFailure="true"
                    stopOnError="true"
                    stopOnRisky="true"
                />
                XML,
        ];

        yield 'risky tests are tolerated but warnings fail the run' => [
            '11.0',
            <<<'XML'
                <phpunit failOnRisky="false" failOnWarning="true"/>
                XML,
            <<<'XML'
                <phpunit
                    failOnRisky="false"
                    failOnWarning="true"
                    stopOnFailure="true"
                    stopOnError="true"
                    stopOnWarning="true"
                />
                XML,
        ];

        yield 'warnings and risky tests are both tolerated' => [
            '13.5',
            <<<'XML'
                <phpunit failOnRisky="false" failOnWarning="false"/>
                XML,
            <<<'XML'
                <phpunit failOnRisky="false" failOnWarning="false" stopOnFailure="true" stopOnError="true"/>
                XML,
        ];

        yield 'only failOnRisky is enabled' => [
            '12.5',
            <<<'XML'
                <phpunit failOnRisky="true"/>
                XML,
            <<<'XML'
                <phpunit failOnRisky="true" stopOnFailure="true" stopOnError="true" stopOnRisky="true"/>
                XML,
        ];

        yield 'only failOnWarning is enabled' => [
            '12.5',
            <<<'XML'
                <phpunit failOnWarning="true"/>
                XML,
            <<<'XML'
                <phpunit failOnWarning="true" stopOnFailure="true" stopOnError="true" stopOnWarning="true"/>
                XML,
        ];

        yield 'PHPUnit warnings are tolerated but PHP warnings fail the run' => [
            '13.5',
            <<<'XML'
                <phpunit failOnRisky="true" failOnWarning="true" failOnPhpunitWarning="false"/>
                XML,
            <<<'XML'
                <phpunit
                    failOnRisky="true"
                    failOnWarning="true"
                    failOnPhpunitWarning="false"
                    stopOnFailure="true"
                    stopOnError="true"
                    stopOnRisky="true"
                />
                XML,
        ];

        // PHPUnit's loader accepts mixed case even though the schema warns about it.
        yield 'failure flags are case insensitive' => [
            '13.5',
            <<<'XML'
                <phpunit failOnRisky="True" failOnPhpunitWarning="false"/>
                XML,
            <<<'XML'
                <phpunit
                    failOnRisky="True"
                    failOnPhpunitWarning="false"
                    stopOnFailure="true"
                    stopOnError="true"
                    stopOnRisky="true"
                />
                XML,
        ];

        // PHPUnit's loader treats "1" as false even though its schema accepts it.
        yield 'numeric failure flags with stopOnDefect already enabled' => [
            '13.5',
            <<<'XML'
                <phpunit failOnRisky="1" failOnWarning="0" stopOnDefect="true"/>
                XML,
            <<<'XML'
                <phpunit failOnRisky="1" failOnWarning="0" stopOnFailure="true" stopOnError="true"/>
                XML,
        ];

        yield 'existing stop conditions for tolerated issues are removed' => [
            '13.5',
            <<<'XML'
                <phpunit
                    stopOnFailure="false"
                    stopOnError="false"
                    stopOnRisky="true"
                    stopOnWarning="true"
                    stopOnSkipped="true"
                    stopOnIncomplete="true"
                    stopOnNotice="true"
                    stopOnDeprecation="true"
                />
                XML,
            <<<'XML'
                <phpunit stopOnFailure="true" stopOnError="true"/>
                XML,
        ];

        yield 'incomplete tests fail the run but skipped tests are allowed' => [
            '9.6',
            <<<'XML'
                <phpunit failOnRisky="false" failOnWarning="false" failOnIncomplete="true" failOnSkipped="false"/>
                XML,
            <<<'XML'
                <phpunit
                    failOnRisky="false"
                    failOnWarning="false"
                    failOnIncomplete="true"
                    failOnSkipped="false"
                    stopOnFailure="true"
                    stopOnIncomplete="true"
                />
                XML,
        ];

        yield 'additional failures outside stopOnDefect' => [
            '10.1',
            <<<'XML'
                <phpunit
                    failOnRisky="true"
                    failOnWarning="true"
                    failOnSkipped="true"
                    failOnNotice="true"
                    failOnDeprecation="true"
                />
                XML,
            <<<'XML'
                <phpunit
                    failOnRisky="true"
                    failOnWarning="true"
                    failOnSkipped="true"
                    failOnNotice="true"
                    failOnDeprecation="true"
                    stopOnDefect="true"
                    stopOnSkipped="true"
                    stopOnNotice="true"
                    stopOnDeprecation="true"
                />
                XML,
        ];

        $failOnDeprecation = <<<'XML'
            <phpunit failOnDeprecation="true"/>
            XML;

        $stopOnDeprecation = <<<'XML'
            <phpunit failOnDeprecation="true" stopOnFailure="true" stopOnError="true" stopOnDeprecation="true"/>
            XML;

        $continueOnDeprecation = <<<'XML'
            <phpunit failOnDeprecation="true" stopOnFailure="true" stopOnError="true"/>
            XML;

        yield 'PHPUnit 10.5.31 fails on all deprecations' => ['10.5.31', $failOnDeprecation, $stopOnDeprecation];

        yield 'PHPUnit 10.5.32 tolerates PHPUnit deprecations' => ['10.5.32', $failOnDeprecation, $continueOnDeprecation];

        yield 'PHPUnit 11.0 fails on all deprecations' => ['11.0', $failOnDeprecation, $stopOnDeprecation];

        yield 'PHPUnit 11.3.3 tolerates PHPUnit deprecations' => ['11.3.3', $failOnDeprecation, $continueOnDeprecation];

        yield 'PHPUnit 11.5 stops on PHP deprecations separately' => ['11.5', $failOnDeprecation, $stopOnDeprecation];

        yield 'both PHP and PHPUnit deprecations fail the run' => [
            '11.4',
            <<<'XML'
                <phpunit failOnDeprecation="true" failOnPhpunitDeprecation="true"/>
                XML,
            <<<'XML'
                <phpunit
                    failOnDeprecation="true"
                    failOnPhpunitDeprecation="true"
                    stopOnFailure="true"
                    stopOnError="true"
                    stopOnDeprecation="true"
                />
                XML,
        ];

        yield 'PHPUnit 13.5 fails on all issues' => [
            '13.5',
            <<<'XML'
                <phpunit failOnAllIssues="true"/>
                XML,
            <<<'XML'
                <phpunit
                    failOnAllIssues="true"
                    stopOnDefect="true"
                    stopOnSkipped="true"
                    stopOnIncomplete="true"
                    stopOnNotice="true"
                    stopOnDeprecation="true"
                />
                XML,
        ];
    }

    public function test_it_deactivates_colors(): void
    {
        $this->assertItChangesXML(
            self::PRE_PHPUNIT_93_CONFIGURATION,
            $this->configManipulator->deactivateColours(...),
            <<<'XML'
                <?xml version="1.0" encoding="UTF-8"?>
                <phpunit
                    backupGlobals="false"
                    backupStaticAttributes="false"
                    bootstrap="app/autoload2.php"
                    colors="false"
                    convertErrorsToExceptions="true"
                    convertNoticesToExceptions="true"
                    convertWarningsToExceptions="true"
                    printerClass="Fake\Printer\Class"
                    processIsolation="false"
                    syntaxCheck="false"
                >
                    <testsuites>
                        <testsuite name="Application Test Suite">
                            <directory>./*Bundle</directory>
                            <exclude>./*Bundle/Fixtures</exclude>
                        </testsuite>
                    </testsuites>
                    <filter>
                        <whitelist>
                            <directory>src/</directory>
                        </whitelist>
                    </filter>
                    <logging>
                        <log type="coverage-html" target="/path/to/tmp"/>
                    </logging>
                </phpunit>
                XML,
        );
    }

    public function test_it_deactivates_colors_when_it_is_not_already_present(): void
    {
        $this->assertItChangesXML(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <phpunit
                backupGlobals="false"
                backupStaticAttributes="false"
                bootstrap="app/autoload2.php"
                convertErrorsToExceptions="true"
                convertNoticesToExceptions="true"
                convertWarningsToExceptions="true"
                printerClass="Fake\Printer\Class"
                processIsolation="false"
                stopOnFailure="false"
                syntaxCheck="false"
            >
            </phpunit>
            XML,
            $this->configManipulator->deactivateColours(...),
            <<<'XML'
                <?xml version="1.0" encoding="UTF-8"?>
                <phpunit
                    backupGlobals="false"
                    backupStaticAttributes="false"
                    bootstrap="app/autoload2.php"
                    colors="false"
                    convertErrorsToExceptions="true"
                    convertNoticesToExceptions="true"
                    convertWarningsToExceptions="true"
                    printerClass="Fake\Printer\Class"
                    processIsolation="false"
                    stopOnFailure="false"
                    syntaxCheck="false"
                >
                </phpunit>
                XML,
        );
    }

    #[DataProvider('resultCachingProvider')]
    public function test_it_deactivates_result_caching(string $version, string $inputXml, string $expectedXml): void
    {
        $this->assertItChangesXML(
            $inputXml,
            function (SafeDOMXPath $xPath) use ($version): void {
                $this->configManipulator->deactivateResultCaching(new Version($version), $xPath);
            },
            $expectedXml,
        );
    }

    public static function resultCachingProvider(): iterable
    {
        yield 'overrides cacheResult when enabled' => [
            '11.0',
            <<<'XML'
                <phpunit bootstrap="app/autoload2.php" cacheResult="true"/>
                XML,
            <<<'XML'
                <phpunit bootstrap="app/autoload2.php" cacheResult="false"/>
                XML,
        ];

        yield 'adds cacheResult when omitted' => [
            '11.0',
            <<<'XML'
                <phpunit/>
                XML,
            <<<'XML'
                <phpunit cacheResult="false"/>
                XML,
        ];

        yield 'PHPUnit 13.2 keeps the execution order' => [
            '13.2',
            <<<'XML'
                <phpunit executionOrder="depends,defects"/>
                XML,
            <<<'XML'
                <phpunit executionOrder="depends,defects" cacheResult="false"/>
                XML,
        ];

        yield 'PHPUnit 13.3 preserves the deprecated cacheResult attribute' => [
            '13.3',
            <<<'XML'
                <phpunit cacheResult="true"/>
                XML,
            <<<'XML'
                <phpunit cacheResult="true" recordTestRunHistory="false"/>
                XML,
        ];

        yield 'PHPUnit 13.3 disables explicitly enabled test run history' => [
            '13.3',
            <<<'XML'
                <phpunit recordTestRunHistory="true"/>
                XML,
            <<<'XML'
                <phpunit recordTestRunHistory="false"/>
                XML,
        ];

        $withExecutionOrder = static fn (string $order, string $expectedOrder): array => [
            '13.3',
            <<<XML
                <phpunit executionOrder="{$order}"/>
                XML,
            <<<XML
                <phpunit executionOrder="{$expectedOrder}" recordTestRunHistory="false"/>
                XML,
        ];

        yield 'defects only' => $withExecutionOrder('defects', 'default');

        yield 'defects first' => $withExecutionOrder('defects,random', 'random');

        yield 'defects last' => $withExecutionOrder('depends,defects', 'depends');

        yield 'duration ascending only' => $withExecutionOrder('duration-ascending', 'default');

        yield 'duration descending only' => $withExecutionOrder('duration-descending', 'default');

        yield 'deprecated duration alias' => $withExecutionOrder('duration', 'default');

        yield 'defects and duration' => $withExecutionOrder('depends,defects,duration-ascending', 'depends');

        yield 'no order requiring the test run history' => $withExecutionOrder('depends,random', 'depends,random');
    }

    public function test_it_sets_stderr_to_false_when_it_exists(): void
    {
        $this->assertItChangesXML(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <phpunit
                stderr="true"
                syntaxCheck="false"
            >
            </phpunit>
            XML,
            $this->configManipulator->deactivateStderrRedirection(...),
            <<<'XML'
                <?xml version="1.0" encoding="UTF-8"?>
                <phpunit
                    stderr="false"
                    syntaxCheck="false"
                >
                </phpunit>
                XML,
        );
    }

    public function test_it_sets_stderr_to_false_when_it_does_not_exist(): void
    {
        $this->assertItChangesXML(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <phpunit
                syntaxCheck="false"
            >
            </phpunit>
            XML,
            $this->configManipulator->deactivateStderrRedirection(...),
            <<<'XML'
                <?xml version="1.0" encoding="UTF-8"?>
                <phpunit
                    stderr="false"
                    syntaxCheck="false"
                >
                </phpunit>
                XML,
        );
    }

    #[DataProvider('resultCacheAndExecutionOrderProvider')]
    public function test_it_handles_result_cache_and_execution_order(string $version, string $inputXml, string $expectedXml): void
    {
        $this->assertItChangesXML(
            $inputXml,
            function (SafeDOMXPath $xPath) use ($version): void {
                $this->configManipulator->handleResultCacheAndExecutionOrder(
                    version: new Version($version),
                    xPath: $xPath,
                    mutationHash: 'a1b2c3',
                    tmpDir: '/tmp',
                );
            },
            $expectedXml,
        );
    }

    public static function resultCacheAndExecutionOrderProvider(): iterable
    {
        $inputXml = <<<'XML'
            <phpunit bootstrap="autoload.php"/>
            XML;

        yield 'PHPUnit 7.1 leaves the configuration untouched' => ['7.1', $inputXml, $inputXml];

        yield 'PHPUnit 7.2 sets only the default execution order' => [
            '7.2',
            $inputXml,
            <<<'XML'
                <phpunit bootstrap="autoload.php" executionOrder="default"/>
                XML,
        ];

        yield 'PHPUnit 7.3 enables the result cache and runs defects first' => [
            '7.3',
            $inputXml,
            <<<'XML'
                <phpunit
                    bootstrap="autoload.php"
                    cacheResult="true"
                    cacheResultFile=".phpunit.result.cache.a1b2c3"
                    executionOrder="defects"
                />
                XML,
        ];

        yield 'PHPUnit 9 replaces the configured result file and execution order' => [
            '9.6',
            <<<'XML'
                <phpunit cacheResult="false" cacheResultFile="project.cache" executionOrder="random"/>
                XML,
            <<<'XML'
                <phpunit cacheResult="true" cacheResultFile=".phpunit.result.cache.a1b2c3" executionOrder="defects"/>
                XML,
        ];

        yield 'PHPUnit 10 replaces the shared cache directory with a directory per mutant' => [
            '10.0',
            <<<'XML'
                <phpunit cacheDirectory="/project/cache"/>
                XML,
            <<<'XML'
                <phpunit
                    cacheDirectory="/tmp/.phpunit.result.cache.a1b2c3"
                    cacheResult="true"
                    executionOrder="defects"
                />
                XML,
        ];

        yield 'PHPUnit 11 uses a cache directory per mutant' => [
            '11.0',
            $inputXml,
            <<<'XML'
                <phpunit
                    bootstrap="autoload.php"
                    cacheResult="true"
                    cacheDirectory="/tmp/.phpunit.result.cache.a1b2c3"
                    executionOrder="defects"
                />
                XML,
        ];

        yield 'PHPUnit 13.3 records test run history per mutant' => [
            '13.3',
            $inputXml,
            <<<'XML'
                <phpunit
                    bootstrap="autoload.php"
                    recordTestRunHistory="true"
                    cacheDirectory="/tmp/.phpunit.result.cache.a1b2c3"
                    executionOrder="defects"
                />
                XML,
        ];
    }

    #[DataProvider('existingPrintersProvider')]
    public function test_it_removes_existing_printers(string $inputXml, string $expectedXml): void
    {
        $this->assertItChangesXML(
            $inputXml,
            $this->configManipulator->removeExistingPrinters(...),
            $expectedXml,
        );
    }

    public static function existingPrintersProvider(): iterable
    {
        yield 'PHPUnit 9 custom printer' => [
            <<<'XML'
                <phpunit bootstrap="autoload.php" printerClass="Printer" printerFile="tests/Printer.php"/>
                XML,
            <<<'XML'
                <phpunit bootstrap="autoload.php"/>
                XML,
        ];

        yield 'PHPUnit 9 TestDox with a printer file' => [
            <<<'XML'
                <phpunit testdox="true" printerFile="tests/Printer.php"/>
                XML,
            <<<'XML'
                <phpunit/>
                XML,
        ];

        yield 'TestDox and its summary are removed while extensions are preserved' => [
            <<<'XML'
                <phpunit testdox="true" testdoxSummary="true">
                    <extensions>
                        <bootstrap class="CustomPrinterExtension"/>
                    </extensions>
                </phpunit>
                XML,
            <<<'XML'
                <phpunit>
                    <extensions>
                        <bootstrap class="CustomPrinterExtension"/>
                    </extensions>
                </phpunit>
                XML,
        ];

        $logging = <<<'XML'
            <phpunit>
                <logging>
                    <testdoxText outputFile="testdox.txt"/>
                </logging>
            </phpunit>
            XML;

        yield 'TestDox log files are left for removeExistingLoggers' => [$logging, $logging];
    }

    #[DataProvider('rootValidationVersionProvider')]
    public function test_it_cannot_validate_invalid_phpunit_xml_configuration(string $version): void
    {
        $xPath = $this->createXPath('<invalid></invalid>');

        $this->expectException(InvalidPhpUnitConfiguration::class);
        $this->expectExceptionMessage('The file "/path/to/phpunit.xml" is not a valid PHPUnit configuration file');

        $this->configManipulator->validate(
            new Version($version),
            '/path/to/phpunit.xml',
            $xPath,
        );
    }

    #[DataProvider('schemaNamespaceProvider')]
    public function test_it_checks_the_schema_location_namespace(string $xml, bool $validatesSchema): void
    {
        if ($validatesSchema) {
            $this->expectException(InvalidPhpUnitConfiguration::class);
            $this->expectExceptionMessage("attribute 'foo'");
        } else {
            $this->expectNotToPerformAssertions();
        }

        $this->configManipulator->validate(
            new Version('9.6'),
            '/path/to/phpunit.xml',
            $this->createXPath($xml),
        );
    }

    public static function schemaNamespaceProvider(): iterable
    {
        $schema = __DIR__ . '/../../../../../vendor/phpunit/phpunit/schema/9.6.xsd';

        yield 'alternate prefix for the XML Schema instance namespace' => [
            <<<XML
                <phpunit xmlns:schema="http://www.w3.org/2001/XMLSchema-instance"
                         schema:noNamespaceSchemaLocation="{$schema}"
                         foo="bar"/>
                XML,
            true,
        ];

        yield 'xsi prefix for an unrelated namespace' => [
            <<<XML
                <phpunit xmlns:xsi="urn:example"
                         xsi:noNamespaceSchemaLocation="{$schema}"
                         foo="bar"/>
                XML,
            false,
        ];
    }

    #[DataProvider('acceptedConfigurationProvider')]
    public function test_it_accepts_the_configuration(string $version, string $xml): void
    {
        $this->expectNotToPerformAssertions();

        $configManipulator = new XmlConfigurationManipulator(
            new PathReplacer(__DIR__),
            __DIR__,
        );

        $configManipulator->validate(
            new Version($version),
            __DIR__ . '/phpunit.xml',
            $this->createXPath($xml),
        );
    }

    public static function acceptedConfigurationProvider(): iterable
    {
        yield 'PHPUnit 9 without a schema' => [
            '9.6',
            <<<'XML'
                <phpunit/>
                XML,
        ];

        yield 'PHPUnit 9 with the xsi namespace but no schema location' => [
            '9.6',
            <<<'XML'
                <phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"/>
                XML,
        ];

        $schema = '../../../../../vendor/phpunit/phpunit/schema/9.6.xsd';

        yield 'PHPUnit 9 resolves the schema relative to the configuration directory' => [
            '9.6',
            <<<XML
                <phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                         xsi:noNamespaceSchemaLocation="{$schema}"/>
                XML,
        ];

        $absoluteSchema = __DIR__ . '/' . $schema;

        yield 'PHPUnit 9 preserves an absolute schema path' => [
            '9.6',
            <<<XML
                <phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                         xsi:noNamespaceSchemaLocation="{$absoluteSchema}"/>
                XML,
        ];

        $unreachableSchema = <<<'XML'
            <phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                     xsi:noNamespaceSchemaLocation="https://unreachable.invalid/phpunit.xsd"
                     foo="bar">
                <invalid/>
            </phpunit>
            XML;

        yield 'PHPUnit 10 skips the declared schema' => ['10.0', $unreachableSchema];

        yield 'PHPUnit 11 skips the declared schema' => ['11.0', $unreachableSchema];

        yield 'PHPUnit 13.5 skips the declared schema' => ['13.5', $unreachableSchema];
    }

    /**
     * @param list<string> $errorMessages
     */
    #[DataProvider('invalidSchemaProvider')]
    public function test_it_rejects_an_invalid_schema_location(
        string $xsdSchema,
        array $errorMessages,
    ): void {
        $configManipulator = new XmlConfigurationManipulator(
            new PathReplacer(__DIR__),
            __DIR__,
        );
        $xPath = $this->createInvalidConfiguration($xsdSchema);

        $version = new Version('9.6');

        set_error_handler(
            // Silence!
            static fn (int $type, string $message, string $file, int $line): bool => true,
            E_ALL,
        );

        try {
            $configManipulator->validate($version, '/path/to/phpunit.xml', $xPath);

            $this->fail('Expected exception to be thrown');
        } catch (InvalidArgumentException|InvalidPhpUnitConfiguration $exception) {
            $this->assertContains(
                Str::toUnixLineEndings($exception->getMessage()),
                $errorMessages,
            );
        } finally {
            restore_error_handler();
        }
    }

    #[DataProvider('schemaProvider')]
    #[Group('integration')]
    public function test_it_reports_schema_violations(string $phpUnitConfigDir, string $xsdSchema): void
    {
        $configManipulator = new XmlConfigurationManipulator(
            new PathReplacer('', '/'),
            $phpUnitConfigDir,
        );

        $xPath = $this->createInvalidConfiguration($xsdSchema);

        try {
            $configManipulator->validate(
                new Version('9.6'),
                '/path/to/phpunit.xml',
                $xPath,
            );

            $this->fail('Expected exception to be thrown');
        } catch (InvalidPhpUnitConfiguration $exception) {
            $infectionPath = sprintf(
                '%s%s',
                OperatingSystem::isWindows() ? 'file:/' : '',
                Path::canonicalize(__DIR__ . '/../../../../../'),
            );

            $errorMessage = str_replace(
                $infectionPath,
                '/path/to/infection',
                Str::toUnixLineEndings($exception->getMessage()),
            );

            $this->assertSame(
                <<<'EOF'
                    The file "/path/to/phpunit.xml" does not pass the XSD schema validation.
                    [Error] Element 'phpunit', attribute 'foo': The attribute 'foo' is not allowed.
                     in /path/to/infection/ (line 6, col 0)
                    [Error] Element 'invalid': This element is not expected.
                     in /path/to/infection/ (line 7, col 0)

                    EOF,
                $errorMessage,
            );
        }
    }

    #[DataProvider('schemaProvider')]
    #[Group('integration')]
    public function test_it_passes_validation_by_xsd(string $phpUnitConfigDir, string $xsdSchema): void
    {
        $configManipulator = new XmlConfigurationManipulator(
            new PathReplacer('', '/'),
            $phpUnitConfigDir,
        );

        $xPath = $this->createXPath(<<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <phpunit
                xsi:noNamespaceSchemaLocation="{$xsdSchema}"
                xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
            >
            </phpunit>
            XML
        );

        $this->expectNotToPerformAssertions();

        $configManipulator->validate(
            new Version('9.6'),
            '/path/to/phpunit.xml',
            $xPath,
        );
    }

    /**
     * @param class-string<Exception>|null $expectedException
     */
    #[DataProvider('libxmlErrorHandlingProvider')]
    public function test_it_restores_libxml_error_handling_after_validation(
        bool $initialInternalErrors,
        string $xml,
        ?string $expectedException,
    ): void {
        $xPath = $this->createXPath($xml);

        if ($expectedException !== null) {
            $this->expectException($expectedException);
        }

        $restoreOriginalLibxmlInternalErrors = self::setLibxmlInternalErrors($initialInternalErrors);

        try {
            $this->configManipulator->validate(
                new Version('9.6'),
                '/path/to/phpunit.xml',
                $xPath,
            );
        } finally {
            $actual = libxml_use_internal_errors();
            $errors = libxml_get_errors();

            $restoreOriginalLibxmlInternalErrors();

            $this->assertSame(
                $initialInternalErrors,
                $actual,
                "Schema validation must restore the caller's libxml error-handling setting, even when it throws.",
            );
            $this->assertSame(
                [],
                $errors,
                'Schema validation must not leave errors in the shared libxml buffer.',
            );
        }
    }

    public function test_it_does_not_include_previous_libxml_errors_in_validation_failures(): void
    {
        $schema = __DIR__ . '/../../../../../vendor/phpunit/phpunit/phpunit.xsd';
        $xPath = $this->createXPath(<<<XML
            <phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                     xsi:noNamespaceSchemaLocation="{$schema}"
                     foo="bar"/>
            XML
        );

        $restoreOriginalLibxmlInternalErrors = self::setLibxmlInternalErrors(true);

        try {
            $document = new DOMDocument();

            $this->assertFalse(
                $document->loadXML('<previous-operation>'),
                'The malformed XML must seed the libxml buffer with an error from a previous operation.',
            );

            $exception = $this->expectToThrow(
                fn () => $this->configManipulator->validate(
                    new Version('9.6'),
                    '/path/to/phpunit.xml',
                    $xPath,
                ),
            );

            $this->assertInstanceOf(InvalidPhpUnitConfiguration::class, $exception);
            $this->assertStringContainsString("attribute 'foo'", $exception->getMessage());
            $this->assertStringNotContainsString(
                'previous-operation',
                $exception->getMessage(),
                'The validation failure must not report errors from a previous XML operation.',
            );
        } finally {
            $restoreOriginalLibxmlInternalErrors();
        }
    }

    public static function libxmlErrorHandlingProvider(): iterable
    {
        $schema = __DIR__ . '/../../../../../vendor/phpunit/phpunit/phpunit.xsd';

        yield 'valid configuration with internal errors disabled' => [
            false,
            <<<XML
                <phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                         xsi:noNamespaceSchemaLocation="{$schema}"/>
                XML,
            'expectedException' => null,
        ];

        yield 'valid configuration with internal errors enabled' => [
            true,
            <<<XML
                <phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                         xsi:noNamespaceSchemaLocation="{$schema}"/>
                XML,
            'expectedException' => null,
        ];

        yield 'invalid configuration with internal errors disabled' => [
            false,
            <<<XML
                <phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                         xsi:noNamespaceSchemaLocation="{$schema}"
                         foo="bar"/>
                XML,
            'expectedException' => InvalidPhpUnitConfiguration::class,
        ];

        yield 'invalid configuration with internal errors enabled' => [
            true,
            <<<XML
                <phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                         xsi:noNamespaceSchemaLocation="{$schema}"
                         foo="bar"/>
                XML,
            'expectedException' => InvalidPhpUnitConfiguration::class,
        ];

        yield 'empty schema path with internal errors disabled' => [
            false,
            <<<'XML'
                <phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                         xsi:noNamespaceSchemaLocation=""/>
                XML,
            'expectedException' => InvalidArgumentException::class,
        ];

        yield 'empty schema path with internal errors enabled' => [
            true,
            <<<'XML'
                <phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                         xsi:noNamespaceSchemaLocation=""/>
                XML,
            'expectedException' => InvalidArgumentException::class,
        ];
    }

    public static function rootValidationVersionProvider(): iterable
    {
        yield 'PHPUnit 9' => ['9.6'];

        yield 'PHPUnit 10' => ['10.0'];
    }

    public function test_it_removes_default_test_suite(): void
    {
        $this->assertItChangesXML(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <phpunit
                defaultTestSuite="unit"
                printerClass="Fake\Printer\Class"
                stopOnFailure="false"
                syntaxCheck="false"
            >
            </phpunit>

            XML,
            $this->configManipulator->removeDefaultTestSuite(...),
            <<<'XML'
                <?xml version="1.0" encoding="UTF-8"?>
                <phpunit
                    printerClass="Fake\Printer\Class"
                    stopOnFailure="false"
                    syntaxCheck="false"
                >
                </phpunit>

                XML,
        );
    }

    public function test_it_removes_the_warning_when_php_is_not_configured_for_development(): void
    {
        $this->assertItChangesXML(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <phpunit
                stopOnFailure="false"
                warnWhenPhpIsNotConfiguredForDevelopment="true"
            >
            </phpunit>

            XML,
            $this->configManipulator->removeWarningWhenPhpIsNotConfiguredForDevelopment(...),
            <<<'XML'
                <?xml version="1.0" encoding="UTF-8"?>
                <phpunit
                    stopOnFailure="false"
                >
                </phpunit>

                XML,
        );
    }

    public static function schemaProvider(): iterable
    {
        $projectDir = Path::canonicalize(__DIR__ . '/../../../../..');

        // With a config directory, a URL mistaken for a path cannot be resolved.
        yield 'XSD URL' => [
            $projectDir,
            'file:///' . ltrim($projectDir, '/') . '/vendor/phpunit/phpunit/phpunit.xsd',
        ];

        yield 'relative XSD path' => [
            '',
            './vendor/phpunit/phpunit/phpunit.xsd',
        ];
    }

    public static function invalidSchemaProvider(): iterable
    {
        yield 'empty' => [
            '',
            ['Invalid schema path found ""'],
        ];

        yield 'directory' => [
            __DIR__,
            [sprintf('Invalid schema path found "%s"', __DIR__)],
        ];

        yield 'invalid path' => [
            '/unknown/path/to/phpunit.xsd',
            ['Invalid schema path found "/unknown/path/to/phpunit.xsd"'],
        ];

        yield 'invalid URL' => [
            'https://unknown.example.com',
            // different libxml2 versions has slightly different error messages
            [
                <<<'EOF'
                    The file "/path/to/phpunit.xml" does not pass the XSD schema validation.
                    [Warning] failed to load external entity "https://unknown.example.com"

                    [Error] Failed to locate the main schema resource at 'https://unknown.example.com'.


                    EOF,
                <<<'EOF'
                    The file "/path/to/phpunit.xml" does not pass the XSD schema validation.
                    [Warning] failed to load "https://unknown.example.com": No such file or directory

                    [Error] Failed to locate the main schema resource at 'https://unknown.example.com'.


                    EOF,
            ],
        ];
    }

    private static function includeCases(string $parent): iterable
    {
        $withoutParent = <<<'XML'
            <phpunit/>
            XML;

        $srcDirs = ['src/', 'examples/'];
        $filteredFiles = ['src/File1.php', 'examples/File2.php'];

        $withSourceDirectories = <<<XML
            <phpunit>
                <{$parent}>
                    <include>
                        <directory>src/</directory>
                        <directory>examples/</directory>
                    </include>
                </{$parent}>
            </phpunit>
            XML;

        yield 'creates an include from source directories' => [
            $withoutParent,
            $srcDirs,
            [],
            $withSourceDirectories,
        ];

        yield 'creates an include from filtered files' => [
            $withoutParent,
            $srcDirs,
            $filteredFiles,
            <<<XML
                <phpunit>
                    <{$parent}>
                        <include>
                            <file>src/File1.php</file>
                            <file>examples/File2.php</file>
                        </include>
                    </{$parent}>
                </phpunit>
                XML,
        ];

        $existingInclude = <<<XML
            <phpunit>
                <{$parent}>
                    <include>
                        <directory suffix=".php">custom-src/</directory>
                        <file>bootstrap.php</file>
                    </include>
                    <exclude>
                        <directory>custom-src/generated/</directory>
                    </exclude>
                </{$parent}>
            </phpunit>
            XML;

        yield 'preserves existing entries without a file filter' => [
            $existingInclude,
            $srcDirs,
            [],
            $existingInclude,
        ];

        yield 'replaces included directories and files while preserving exclusions' => [
            $existingInclude,
            $srcDirs,
            $filteredFiles,
            <<<XML
                <phpunit>
                    <{$parent}>
                        <include>
                            <file>src/File1.php</file>
                            <file>examples/File2.php</file>
                        </include>
                        <exclude>
                            <directory>custom-src/generated/</directory>
                        </exclude>
                    </{$parent}>
                </phpunit>
                XML,
        ];

        yield 'populates an empty include with source directories' => [
            <<<XML
                <phpunit>
                    <{$parent}>
                        <include/>
                    </{$parent}>
                </phpunit>
                XML,
            $srcDirs,
            [],
            $withSourceDirectories,
        ];

        yield 'XML entity in a source directory name' => [
            $withoutParent,
            ['src/A&amp;B'],
            [],
            <<<XML
                <phpunit>
                    <{$parent}>
                        <include>
                            <directory>src/A&amp;amp;B</directory>
                        </include>
                    </{$parent}>
                </phpunit>
                XML,
        ];

        yield 'XML entity in a filtered file name' => [
            $withoutParent,
            $srcDirs,
            ['src/A&amp;B.php'],
            <<<XML
                <phpunit>
                    <{$parent}>
                        <include>
                            <file>src/A&amp;amp;B.php</file>
                        </include>
                    </{$parent}>
                </phpunit>
                XML,
        ];
    }

    /**
     * @return Closure():void
     */
    private static function setLibxmlInternalErrors(bool $internalErrors): Closure
    {
        $original = libxml_use_internal_errors($internalErrors);

        return static function () use ($original): void {
            libxml_clear_errors();
            libxml_use_internal_errors($original);
        };
    }

    /**
     * @param Closure(SafeDOMXPath):void $changeXml
     */
    private function assertItChangesXML(string $inputXml, Closure $changeXml, string $expectedXml): void
    {
        $xPath = $this->createXPath($inputXml);

        $changeXml($xPath);

        $actualXml = $xPath->document->saveXML();

        $this->assertNotFalse($actualXml);
        $this->assertXmlStringEqualsXmlString($expectedXml, $actualXml);
    }

    private function createInvalidConfiguration(string $xsdSchema): SafeDOMXPath
    {
        return $this->createXPath(<<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <phpunit
                xsi:noNamespaceSchemaLocation="{$xsdSchema}"
                xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                foo="bar"
            >
                <invalid></invalid>
            </phpunit>
            XML
        );
    }

    private function createXPath(string $xml): SafeDOMXPath
    {
        return SafeDOMXPath::fromString(
            $xml,
            preserveWhiteSpace: false,
            formatOutput: true,
        );
    }
}
