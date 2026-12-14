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

namespace Infection\Metrics\Percentage;

use function max;
use function min;
use Webmozart\Assert\Assert;

/**
 * @internal
 */
final readonly class PercentageThresholds
{
    public const float DEFAULT_MEDIUM = 50.;

    public const float DEFAULT_HIGH = 90.;

    private function __construct(
        private float $medium,
        private float $high,
    ) {
    }

    public static function create(
        ?float $medium = null,
        ?float $high = null,
    ): self {
        $medium ??= min(self::DEFAULT_MEDIUM, $high ?? self::DEFAULT_HIGH);
        $high ??= max(self::DEFAULT_HIGH, $medium);

        Assert::range($medium, 0., 100., 'The medium threshold must be between 0 and 100.');
        Assert::range($high, 0., 100., 'The high threshold must be between 0 and 100.');
        Assert::lessThanEq($medium, $high, 'The medium threshold must be less than or equal to the high threshold.');

        return new self($medium, $high);
    }

    public function levelFor(float $percentage): PercentageLevel
    {
        if ($percentage < $this->medium) {
            return PercentageLevel::LOW;
        }

        if ($percentage < $this->high) {
            return PercentageLevel::MEDIUM;
        }

        return PercentageLevel::HIGH;
    }
}
