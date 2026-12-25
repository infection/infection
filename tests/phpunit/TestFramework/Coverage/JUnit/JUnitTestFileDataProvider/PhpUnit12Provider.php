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

use Infection\CannotBeInstantiated;
use Infection\TestFramework\Coverage\JUnit\TestFileTimeData;
use Infection\TestFramework\Coverage\JUnit\TestNotFound;
use function Safe\file_get_contents;
use Symfony\Component\Filesystem\Path;

final class PhpUnit12Provider
{
    use CannotBeInstantiated;

    private const string FIXTURES_DIR = __DIR__ . '/../../Fixtures';

    public static function infoProvider(): iterable
    {
        $junitXml = file_get_contents(
            Path::canonicalize(self::FIXTURES_DIR . '/phpunit-12-0/junit.xml'),
        );

        yield 'TestCase classname' => [
            $junitXml,
            'Infection\E2ETests\PHPUnit_12_0\Tests\Covered\CalculatorTest',
            new TestFileTimeData(
                '/path/to/infection/tests/e2e/PHPUnit_12-0/tests/Covered/CalculatorTest.php',
                0.022453,
            ),
        ];

        yield 'test ID of a simple test' => [
            $junitXml,
            'Infection\E2ETests\PHPUnit_12_0\Tests\Covered\CalculatorTest::test_multiply',
            TestNotFound::class,
        ];

        yield 'test method of a simple test' => [
            $junitXml,
            'test_multiply',
            TestNotFound::class,
        ];

        yield 'test ID of a test with a data provider with a numerical key' => [
            $junitXml,
            'Infection\E2ETests\PHPUnit_12_0\Tests\Covered\CalculatorTest::test_subtract#0',
            TestNotFound::class,
        ];

        yield 'test ID of a test with a data provider with a string key' => [
            $junitXml,
            'Infection\E2ETests\PHPUnit_12_0\Tests\Covered\CalculatorTest::test_subtract#with a key',
            TestNotFound::class,
        ];

        yield 'test ID of a test with a data provider with a string key with special characters' => [
            $junitXml,
            'Infection\E2ETests\PHPUnit_12_0\Tests\Covered\CalculatorTest::test_subtract#with a key with (\'&quot;#::&amp;) special characters',
            TestNotFound::class,
        ];

        yield 'test method of a test with a data provider' => [
            $junitXml,
            'test_subtract',
            TestNotFound::class,
        ];

        yield 'test case of a data provider' => [
            $junitXml,
            'Infection\E2ETests\PHPUnit_12_0\Tests\Covered\CalculatorTest::test_subtract',
            new TestFileTimeData(
                '',
                0.003307,
            ),
        ];

        yield 'test ID of a test with an external data provider with a numerical key' => [
            $junitXml,
            'Infection\E2ETests\PHPUnit_12_0\Tests\Covered\CalculatorTest::test_add#0',
            TestNotFound::class,
        ];

        yield 'test ID of a test with an external data provider with a string key' => [
            $junitXml,
            'Infection\E2ETests\PHPUnit_12_0\Tests\Covered\CalculatorTest::test_add#with a key',
            TestNotFound::class,
        ];

        yield 'test ID of a test with an external data provider with a string key with special characters' => [
            $junitXml,
            'Infection\E2ETests\PHPUnit_12_0\Tests\Covered\CalculatorTest::test_add#with a key with (\'&quot;#::&amp;) special characters',
            TestNotFound::class,
        ];

        yield 'test method of a test with an external data provider' => [
            $junitXml,
            'test_add',
            TestNotFound::class,
        ];

        yield 'test case of an external data provider' => [
            $junitXml,
            'Infection\E2ETests\PHPUnit_12_0\Tests\Covered\CalculatorTest::test_add',
            new TestFileTimeData(
                '',
                0.011771,
            ),
        ];

        yield 'test class in multiple test suites' => [
            <<<'XML'
                <?xml version="1.0" encoding="UTF-8"?>
                <testsuites>
                  <testsuite name="unit" tests="1" assertions="1" errors="0" failures="0" skipped="0" time="0.002265">
                    <testsuite name="Demo\Tests\Unit\PriceTest" file="/path/to/tests/Unit/PriceTest.php" tests="1" assertions="1" errors="0" failures="0" skipped="0" time="0.002265">
                      <testcase name="test_it_adds_the_tax" file="/path/to/tests/Unit/PriceTest.php" line="10" class="Demo\Tests\Unit\PriceTest" classname="Demo.Tests.Unit.PriceTest" assertions="1" time="0.002265"/>
                    </testsuite>
                  </testsuite>
                  <testsuite name="all" tests="1" assertions="1" errors="0" failures="0" skipped="0" time="0.001874">
                    <testsuite name="Demo\Tests\Unit\PriceTest" file="/path/to/tests/Unit/PriceTest.php" tests="1" assertions="1" errors="0" failures="0" skipped="0" time="0.001874">
                      <testcase name="test_it_adds_the_tax" file="/path/to/tests/Unit/PriceTest.php" line="10" class="Demo\Tests\Unit\PriceTest" classname="Demo.Tests.Unit.PriceTest" assertions="1" time="0.001874"/>
                    </testsuite>
                  </testsuite>
                </testsuites>
                XML,
            'Demo\Tests\Unit\PriceTest',
            new TestFileTimeData(
                '/path/to/tests/Unit/PriceTest.php',
                0.002265,
            ),
        ];

        yield 'test suite with the same name as the test class' => [
            <<<'XML'
                <?xml version="1.0" encoding="UTF-8"?>
                <testsuites>
                  <testsuite name="App\Tests\PriceTest" tests="1" assertions="1" errors="0" failures="0" skipped="0" time="0.010">
                    <testsuite name="App\Tests\PriceTest" file="/path/to/tests/PriceTest.php" tests="1" assertions="1" errors="0" failures="0" skipped="0" time="0.003">
                      <testcase name="test_it_adds_the_tax" file="/path/to/tests/PriceTest.php" line="10" class="App\Tests\PriceTest" classname="App.Tests.PriceTest" assertions="1" time="0.003"/>
                    </testsuite>
                  </testsuite>
                </testsuites>
                XML,
            'App\Tests\PriceTest',
            new TestFileTimeData(
                '/path/to/tests/PriceTest.php',
                0.003,
            ),
        ];
    }
}
