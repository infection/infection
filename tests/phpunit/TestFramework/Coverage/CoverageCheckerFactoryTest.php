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

namespace Infection\Tests\TestFramework\Coverage;

use Infection\AbstractTestFramework\TestFrameworkAdapter;
use Infection\FileSystem\FileSystem;
use Infection\TestFramework\Coverage\CoverageChecker;
use Infection\TestFramework\Coverage\CoverageCheckerFactory;
use Infection\TestFramework\Coverage\JUnit\JUnitReportLocator;
use Infection\TestFramework\Coverage\XmlReport\IndexXmlCoverageLocator;
use Infection\Tests\Configuration\ConfigurationBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CoverageCheckerFactory::class)]
final class CoverageCheckerFactoryTest extends TestCase
{
    public function test_it_creates_a_coverage_checker_for_the_adapter(): void
    {
        $configuration = ConfigurationBuilder::withMinimalTestData()
            ->withSkipCoverage(skipCoverage: true)
            ->withSkipInitialTests(skipInitialTests: true)
            ->withInitialTestsPhpOptions('-d memory_limit=1G')
            ->withCoveragePath('coverage')
            ->build()
        ;
        $fileSystem = $this->createStub(FileSystem::class);
        $jUnitReportLocator = JUnitReportLocator::create($fileSystem, 'coverage');
        $indexXmlCoverageLocator = IndexXmlCoverageLocator::create($fileSystem, 'coverage');
        $adapter = $this->createMock(TestFrameworkAdapter::class);
        $adapter->expects($this->once())->method('hasJUnitReport')->willReturn(true);
        $adapter->expects($this->once())->method('getName')->willReturn('framework');

        $factory = new CoverageCheckerFactory(
            $configuration,
            $jUnitReportLocator,
            $indexXmlCoverageLocator,
        );

        $this->assertEquals(
            new CoverageChecker(
                skipCoverage: true,
                skipInitialTests: true,
                initialTestPhpOptions: '-d memory_limit=1G',
                coveragePath: 'coverage',
                jUnitReport: true,
                jUnitReportLocator: $jUnitReportLocator,
                testFrameworkAdapterName: 'framework',
                indexXmlCoverageLocator: $indexXmlCoverageLocator,
            ),
            $factory->create($adapter),
        );
    }
}
