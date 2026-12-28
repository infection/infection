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

namespace Infection\Tests\TestFramework\PHPStan\Version;

use Infection\TestFramework\Common\Version\BaseVersion;
use Infection\TestFramework\PHPStan\Version\Version;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(BaseVersion::class)]
#[CoversClass(Version::class)]
final class VersionTest extends TestCase
{
    #[DataProvider('versionProvider')]
    public function test_it_reports_whether_the_version_is_supported(string $version, bool $expected): void
    {
        $this->assertSame($expected, (new Version($version))->isSupported());
    }

    public static function versionProvider(): iterable
    {
        yield 'version 0.12.0' => ['0.12.0', false];

        yield 'version 1.0.x-dev' => ['1.0.x-dev@cfa0299', false];

        yield 'version 1.11.0' => ['1.11.0', false];

        yield 'version 1.12.26' => ['1.12.26', false];

        yield 'version 1.12.x-dev' => ['1.12.x-dev@asgar3', true];

        yield 'version 1.12.27' => ['1.12.27', true];

        yield 'version 1.12.28' => ['1.12.28', true];

        yield 'version 1.13.0' => ['1.13.0', true];

        yield 'version 1.13.x-dev' => ['1.13.x-dev@cfa0299', true];

        yield 'version 2.0.0' => ['2.0.0', false];

        yield 'version 2.0.17' => ['2.0.17', false];

        yield 'version 2.0.x-dev' => ['2.0.x-dev@cfa0299', false];

        yield 'version 2.1.1' => ['2.1.1', false];

        yield 'version 2.1.16' => ['2.1.16', false];

        yield 'version 2.1.x-dev' => ['2.1.x-dev@cfa0299', true];

        yield 'version 2.1.17' => ['2.1.17', true];

        yield 'version 2.2.0' => ['2.2.0', true];

        yield 'version 2.2.x-dev' => ['2.2.x-dev@cfa0299', true];

        yield 'version 3.0.0' => ['3.0.0', true];

        yield 'phpstan-src development build' => ['dev-648dbd911cef28707338fe5c25875d50e7875391@648dbd9', true];
    }
}
