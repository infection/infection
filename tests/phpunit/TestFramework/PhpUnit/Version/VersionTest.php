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

namespace Infection\Tests\TestFramework\PhpUnit\Version;

use Infection\TestFramework\Common\Version\BaseVersion;
use Infection\TestFramework\PhpUnit\Version\Version;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(BaseVersion::class)]
#[CoversClass(Version::class)]
final class VersionTest extends TestCase
{
    #[DataProvider('executionOrderProvider')]
    public function test_supports_execution_order_defects_random(bool $expected, string $version): void
    {
        $this->assertSame($expected, (new Version($version))->supportsExecutionOrderDefectsRandom());
    }

    public static function executionOrderProvider(): iterable
    {
        yield [false, '10.0'];

        yield [false, '10.5.47'];

        yield [true, '10.5.48'];

        yield [true, '10.5.999'];

        yield [false, '11.0'];

        yield [false, '11.5.26'];

        yield [true, '11.5.27'];

        yield [true, '11.5.599'];

        yield [false, '12.0'];

        yield [false, '12.1'];

        yield [false, '12.2.6'];

        yield [true, '12.2.7'];

        yield [true, '12.2.99'];

        // because it's silently ignored https://github.com/infection/infection/pull/3458#discussion_r3743322156
        yield [false, '13.0'];

        yield [false, '13.2.99'];

        yield [false, '13.3'];

        yield [false, '14.0'];
    }

    #[DataProvider('coverageWithoutSourceProvider')]
    public function test_supports_coverage_without_source(string $version, bool $expected): void
    {
        $this->assertSame($expected, (new Version($version))->supportsExcludingSourceFromCoverage());
    }

    public static function coverageWithoutSourceProvider(): iterable
    {
        yield ['11.5.599', false];

        yield ['12.0', false];

        yield ['12.5', true];

        yield ['13.0', true];
    }

    public function test_it_distinguishes_the_major_version_from_the_first_minor_release(): void
    {
        $version = new Version('10');

        $this->assertTrue($version->usesHashForDataSets());
        $this->assertTrue($version->requiresCoverageElement());
        $this->assertFalse($version->reportsSchemaErrorsAsWarnings());
        $this->assertFalse($version->requiresSeparateStopOnError());
    }
}
