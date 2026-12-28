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

namespace Infection\Tests\TestFramework\Coverage\JUnit\JUnitTestFileDataProvider;

use Infection\TestFramework\Coverage\JUnit\JUnitTestFileDataProvider;
use Infection\TestFramework\Coverage\JUnit\TestFileTimeData;
use Infection\TestFramework\Coverage\Locator\FixedLocator;
use Infection\TestFramework\XML\InvalidXml;
use Infection\Tests\TestingUtility\FS;
use Infection\Tests\TestingUtility\PHPUnit\DataProviderFactory;
use Infection\Tests\TestingUtility\PHPUnit\ExpectsThrowables;
use function is_string;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use function Safe\file_put_contents;
use function Safe\unlink;
use Symfony\Component\Filesystem\Path;
use Throwable;

#[Group('integration')]
#[CoversClass(JUnitTestFileDataProvider::class)]
final class JUnitTestFileDataProviderTest extends TestCase
{
    use ExpectsThrowables;

    private string $generatedJunitPath;

    #[Override]
    protected function setUp(): void
    {
        $this->generatedJunitPath = FS::tmpFile('JUnitTestFileDataProviderTest');
    }

    #[Override]
    protected function tearDown(): void
    {
        unlink($this->generatedJunitPath);
    }

    /**
     * @param TestFileTimeData|class-string<Throwable> $expected
     */
    #[DataProvider('infoProvider')]
    public function test_it_can_get_the_test_info_for_a_given_test_id(
        string $xml,
        string $testId,
        TestFileTimeData|string $expected,
    ): void {
        $provider = $this->createProvider(
            $this->createJUnit($xml),
        );

        if (is_string($expected)) {
            $this->expectException($expected);

            $provider->getTestFileInfo($testId);
        } else {
            $actual = $provider->getTestFileInfo($testId);

            $this->assertEquals($expected, $actual);
        }
    }

    /**
     * @param TestFileTimeData|class-string<Throwable> $expected
     */
    #[DataProvider('infoProvider')]
    public function test_it_is_idempotent(
        string $xml,
        string $testId,
        TestFileTimeData|string $expected,
    ): void {
        $provider = $this->createProvider(
            $this->createJUnit($xml),
        );

        if (is_string($expected)) {
            $resultOfTheFirstCall = $this->expectToThrow(
                static fn (): TestFileTimeData => $provider->getTestFileInfo($testId),
            );
            $resultOfTheSecondCall = $this->expectToThrow(
                static fn (): TestFileTimeData => $provider->getTestFileInfo($testId),
            );

            $this->assertEquals($resultOfTheFirstCall, $resultOfTheSecondCall);
        } else {
            $resultOfTheFirstCall = $provider->getTestFileInfo($testId);
            $resultOfTheSecondCall = $provider->getTestFileInfo($testId);

            $this->assertEquals($resultOfTheFirstCall, $resultOfTheSecondCall);
        }
    }

    public static function infoProvider(): iterable
    {
        yield from DataProviderFactory::prefix(
            '[PHPUnit 09] ',
            PhpUnit09Provider::infoProvider(),
        );

        yield from DataProviderFactory::prefix(
            '[PHPUnit 10] ',
            PhpUnit10Provider::infoProvider(),
        );

        yield from DataProviderFactory::prefix(
            '[PHPUnit 11] ',
            PhpUnit11Provider::infoProvider(),
        );

        yield from DataProviderFactory::prefix(
            '[PHPUnit 12] ',
            PhpUnit12Provider::infoProvider(),
        );

        // https://codeception.com/docs/UnitTests
        yield from DataProviderFactory::prefix(
            '[Codeception (unit)] ',
            CodeceptionUnitProvider::infoProvider(),
        );

        // https://codeception.com/docs/BDD
        yield from DataProviderFactory::prefix(
            '[Codeception (BDD style)] ',
            CodeceptionBDDProvider::infoProvider(),
        );

        // https://codeception.com/docs/AdvancedUsage#Cest-Classes
        yield from DataProviderFactory::prefix(
            '[Codeception (Cest style)] ',
            CodeceptionCestProvider::infoProvider(),
        );

        yield 'test case present in multiple test suites' => [
            <<<'XML'
                <?xml version="1.0" encoding="UTF-8"?>
                <testsuites>
                  <testsuite name="All" tests="2">
                    <testsuite name="Unit" tests="1">
                      <testsuite name="Acme\ServiceTest" file="/path/to/ServiceTest.php" tests="1" time="0.1">
                        <testcase name="test_it_works" class="Acme\ServiceTest" file="/path/to/ServiceTest.php" time="0.1"/>
                      </testsuite>
                    </testsuite>
                    <testsuite name="Everything" tests="1">
                      <testsuite name="Acme\ServiceTest" file="/path/to/ServiceTest.php" tests="1" time="0.2">
                        <testcase name="test_it_works" class="Acme\ServiceTest" file="/path/to/ServiceTest.php" time="0.2"/>
                      </testsuite>
                    </testsuite>
                  </testsuite>
                </testsuites>
                XML,
            'Acme\ServiceTest',
            new TestFileTimeData(
                '/path/to/ServiceTest.php',
                0.1,
            ),
        ];

        yield 'invalid XML' => [
            '',
            'Acme\Service',
            InvalidXml::class,
        ];
    }

    private function createProvider(string $file): JUnitTestFileDataProvider
    {
        return new JUnitTestFileDataProvider(
            new FixedLocator($file),
        );
    }

    private function createJUnit(string $contents): string
    {
        $pathname = Path::canonicalize($this->generatedJunitPath);
        file_put_contents($pathname, $contents);

        return $pathname;
    }
}
