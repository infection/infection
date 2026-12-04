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

namespace Infection\Tests\Metrics\Percentage;

use Infection\Metrics\Percentage\PercentageLevel;
use Infection\Metrics\Percentage\PercentageThresholds;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PercentageThresholds::class)]
final class PercentageThresholdsTest extends TestCase
{
    #[DataProvider('percentageProvider')]
    public function test_it_returns_the_level_for_a_percentage(
        float $percentage,
        PercentageLevel $expected,
        ?float $medium = null,
        ?float $high = null,
    ): void {
        $thresholds = PercentageThresholds::create($medium, $high);
        $actual = $thresholds->levelFor($percentage);

        $this->assertSame($expected, $actual);
    }

    public static function percentageProvider(): iterable
    {
        yield 'below the default medium threshold' => [49.99, PercentageLevel::LOW];

        yield 'at the default medium threshold' => [50., PercentageLevel::MEDIUM];

        yield 'below the default high threshold' => [89.99, PercentageLevel::MEDIUM];

        yield 'at the default high threshold' => [90., PercentageLevel::HIGH];

        yield 'at the custom medium threshold' => [
            'percentage' => 60.5,
            'expected' => PercentageLevel::MEDIUM,
            'medium' => 60.5,
        ];

        yield 'below a high threshold that lowers the omitted medium threshold' => [
            'percentage' => 39.9,
            'expected' => PercentageLevel::LOW,
            'high' => 40.,
        ];

        yield 'at a high threshold that lowers the omitted medium threshold' => [
            'percentage' => 40.,
            'expected' => PercentageLevel::HIGH,
            'high' => 40.,
        ];

        yield 'just below a medium threshold that raises the omitted high threshold' => [
            'percentage' => 94.9,
            'expected' => PercentageLevel::LOW,
            'medium' => 95.,
        ];

        yield 'at a medium threshold that raises the omitted high threshold' => [
            'percentage' => 95.,
            'expected' => PercentageLevel::HIGH,
            'medium' => 95.,
        ];

        yield 'equal thresholds skip the medium level' => [
            'percentage' => 75.,
            'expected' => PercentageLevel::HIGH,
            'medium' => 75.,
            'high' => 75.,
        ];
    }

    #[DataProvider('invalidThresholdsProvider')]
    public function test_it_rejects_invalid_thresholds(float $medium, float $high, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        PercentageThresholds::create($medium, $high);
    }

    public static function invalidThresholdsProvider(): iterable
    {
        yield 'medium below zero' => [
            -1.,
            90.,
            'The medium threshold must be between 0 and 100.',
        ];

        yield 'high above 100' => [
            50.,
            101.,
            'The high threshold must be between 0 and 100.',
        ];

        yield 'medium above high' => [
            91.,
            90.,
            'The medium threshold must be less than or equal to the high threshold.',
        ];
    }
}
