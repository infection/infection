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

use Infection\Metrics\Percentage\PercentageLevel;
use Infection\Report\SVG\SvgBadgeBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;
use function str_replace;

#[CoversClass(SvgBadgeBuilder::class)]
final class SvgBadgeBuilderTest extends TestCase
{
    public function test_it_builds_the_badge_svg(): void
    {
        $expected = <<<'SVG'
            <svg xmlns="http://www.w3.org/2000/svg" width="140" height="20" viewBox="0 0 140 20" role="img" aria-label="mutation score: 69%">
              <title>mutation score: 69%</title>
              <clipPath id="CLIP_ID"><rect width="140" height="20" rx="3"/></clipPath>
              <g clip-path="url(#CLIP_ID)">
                <rect width="96" height="20" fill="#555"/>
                <rect x="96" width="44" height="20" fill="#dfb317"/>
              </g>
              <g fill="#fff" text-anchor="middle" font-family="Verdana,Geneva,DejaVu Sans,sans-serif" font-size="11">
                <text x="48" y="15" fill="#010101" fill-opacity=".3">mutation score</text>
                <text x="48" y="14">mutation score</text>
                <text x="118" y="14" fill="#111">69%</text>
              </g>
            </svg>
            SVG;

        $badge = self::build(displayedMsi: 69.);

        $clipId = (string) $badge->clipPath['id'];
        $svg = $badge->asXML();

        $this->assertMatchesRegularExpression('/^r[0-9a-f]+\.[0-9]+$/', $clipId);
        $this->assertIsString($svg);
        $this->assertXmlStringEqualsXmlString(str_replace('CLIP_ID', $clipId, $expected), $svg);
    }

    public function test_it_generates_a_clip_id_for_each_badge(): void
    {
        $first = self::build();
        $second = self::build();

        $firstClipId = (string) $first->clipPath['id'];
        $secondClipId = (string) $second->clipPath['id'];

        $this->assertNotSame($firstClipId, $secondClipId);
    }

    #[DataProvider('colorProvider')]
    public function test_it_uses_the_background_color_for_the_score_level(
        PercentageLevel $scoreLevel,
        string $expectedColor,
    ): void {
        $badge = self::build(scoreLevel: $scoreLevel);

        $this->assertSame($expectedColor, (string) ($badge->g[0]->rect[1]['fill'] ?? ''));
    }

    public static function colorProvider(): iterable
    {
        yield 'low' => [PercentageLevel::LOW, '#e05d44'];

        yield 'high' => [PercentageLevel::HIGH, '#4c1'];
    }

    public function test_it_fits_and_escapes_a_custom_label(): void
    {
        $label = 'API & "UI" <Métriques>';

        $badge = self::build(label: $label);

        $width = (int) $badge['width'];

        $this->assertSame($label . ': 75%', (string) $badge->title);
        $this->assertSame($label . ': 75%', (string) $badge['aria-label']);
        $this->assertSame($label, (string) ($badge->g[1]->text[1] ?? ''));
        $this->assertGreaterThan(140, $width);
        $this->assertSame("0 0 {$width} 20", (string) $badge['viewBox']);
    }

    #[DataProvider('wideLabelProvider')]
    public function test_it_keeps_wide_labels_within_the_label_background(
        string $label,
        int $minimumHalfWidth,
    ): void {
        $badge = self::build(label: $label);

        $labelWidth = (int) ($badge->g[0]->rect[0]['width'] ?? 0);
        $labelCenter = (int) ($badge->g[1]->text[1]['x'] ?? 0);

        $this->assertGreaterThanOrEqual($minimumHalfWidth, $labelCenter);
        $this->assertGreaterThanOrEqual($minimumHalfWidth, $labelWidth - $labelCenter);
    }

    public static function wideLabelProvider(): iterable
    {
        // Distances from the text anchor to the furthest glyph edge in DejaVu Sans at 11 px, rounded up.
        yield 'long uppercase label' => ['MUTATION COVERAGE STANDARD FOR QUALITY ASSURANCE', 166];

        yield 'repeated wide ASCII glyph' => ['WWWWWWWWWW', 55];

        yield 'repeated em dash' => ['——————————', 55];
    }

    public function test_it_keeps_a_label_with_narrow_glyphs_compact(): void
    {
        $badge = self::build(label: 'API mutation score');

        $width = (int) $badge['width'];

        $this->assertLessThanOrEqual(170, $width);
    }

    public function test_it_replaces_invalid_label_characters(): void
    {
        $badge = self::build(label: "API\x01\xFF");

        $title = (string) $badge->title;

        $this->assertSame("API\u{FFFD}\u{FFFD}: 75%", $title);
    }

    private static function build(
        float $displayedMsi = 75.,
        PercentageLevel $scoreLevel = PercentageLevel::MEDIUM,
        string $label = 'mutation score',
    ): SimpleXMLElement {
        return new SimpleXMLElement(
            SvgBadgeBuilder::build($displayedMsi, $scoreLevel, $label),
        );
    }
}
