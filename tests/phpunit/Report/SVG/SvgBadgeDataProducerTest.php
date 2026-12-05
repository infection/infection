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

namespace Infection\Tests\Report\SVG;

use Infection\Metrics\Percentage\PercentageThresholds;
use Infection\Report\SVG\SvgBadgeDataProducer;
use Infection\Tests\Reporter\CreateMetricsCalculator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

#[CoversClass(SvgBadgeDataProducer::class)]
final class SvgBadgeDataProducerTest extends TestCase
{
    use CreateMetricsCalculator;

    public function test_it_reports_the_msi_as_an_svg_badge(): void
    {
        $metricsCalculator = self::createCompleteMetricsCalculator();
        $producer = new SvgBadgeDataProducer(
            $metricsCalculator->getMutationScoreIndicator(...),
            PercentageThresholds::create(),
            'mutation score',
        );

        $svg = $producer->produce();

        $this->assertStringContainsString('<title>mutation score: 69%</title>', $svg);
    }

    #[DataProvider('msiProvider')]
    public function test_it_shows_the_rounded_down_msi_in_a_color_matching_its_quality(
        float $msi,
        string $expectedScore,
        string $expectedColor,
    ): void {
        $producer = new SvgBadgeDataProducer(
            static fn (): float => $msi,
            PercentageThresholds::create(),
            'mutation score',
        );
        $svg = $producer->produce();

        // Also checks that the badge is well-formed XML.
        $badge = new SimpleXMLElement($svg);

        $this->assertSame('mutation score: ' . $expectedScore, (string) $badge['aria-label']);
        $this->assertStringContainsString('<text x="118" y="14" fill="#111">' . $expectedScore . '</text>', $svg);
        $this->assertSame($expectedColor, (string) ($badge->g[0]->rect[1]['fill'] ?? ''));
    }

    public static function msiProvider(): iterable
    {
        yield 'no mutation killed' => [0., '0%', '#e05d44'];

        yield 'just below the low threshold' => [49.99, '49%', '#e05d44'];

        yield 'low threshold' => [50., '50%', '#dfb317'];

        yield 'just below the medium threshold' => [89.99, '89%', '#dfb317'];

        yield 'medium threshold' => [90., '90%', '#4c1'];

        yield 'all mutations killed' => [100., '100%', '#4c1'];
    }

    public function test_it_uses_the_unrounded_score_for_custom_thresholds(): void
    {
        $producer = new SvgBadgeDataProducer(
            static fn (): float => 75.5,
            PercentageThresholds::create(high: 75.5),
            'mutation score',
        );
        $svg = $producer->produce();

        $this->assertStringContainsString('<title>mutation score: 75%</title>', $svg);
        $this->assertStringContainsString('fill="#4c1"', $svg);
    }
}
