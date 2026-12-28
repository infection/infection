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

namespace Infection\TestFramework\PHPStan\Version;

use function explode;
use Infection\TestFramework\Common\Version\BaseVersion;
use function str_starts_with;

/**
 * @internal
 */
final class Version extends BaseVersion
{
    public const string MINIMUM_VERSION_SUPPORTED_1_X = '1.12.27';

    public const string MINIMUM_VERSION_SUPPORTED_2_X = '2.1.17';

    private const int VERSION_1 = 1;

    private const int VERSION_2 = 2;

    public function isSupported(): bool
    {
        $version = $this->value;

        // Allow development builds when running on phpstan-src itself.
        if (str_starts_with($version, 'dev-')) {
            return true;
        }

        $majorVersion = (int) explode('.', $version)[0];

        if ($majorVersion > self::VERSION_2) {
            return true;
        }

        if ($majorVersion === self::VERSION_2) {
            return $this->isAtLeast(self::MINIMUM_VERSION_SUPPORTED_2_X)
                || str_starts_with($version, '2.1.x-dev');
        }

        return $majorVersion === self::VERSION_1
            && (
                $this->isAtLeast(self::MINIMUM_VERSION_SUPPORTED_1_X)
                || str_starts_with($version, '1.12.x-dev')
            );
    }
}
