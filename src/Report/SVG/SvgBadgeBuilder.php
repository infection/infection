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

namespace Infection\Report\SVG;

use const ENT_DISALLOWED;
use const ENT_QUOTES;
use const ENT_SUBSTITUTE;
use const ENT_XML1;
use function htmlspecialchars;
use Infection\CannotBeInstantiated;
use Infection\Metrics\Percentage\PercentageLevel;
use function intdiv;
use function mb_strwidth;
use function Safe\preg_match_all;
use function sprintf;
use function uniqid;

/**
 * Builds a static badge with the Mutation Score Indicator. The badge can be served from a private repository or used
 * as a GitLab badge, e.g. from a CI job artifact.
 *
 * @see https://github.com/badges/shields/blob/c806290ae34e6e8f585d88b371f2087e4f5d3978/badge-maker/lib/badge-renderers.js#L446-L493 Shields.io flat badge renderer.
 * @see https://github.com/badgen/badgen/blob/13431a5a7af6a8710cf6044980419a22b7a5d447/src/index.ts#L80-L118 Badgen SVG rendering and generated mask IDs.
 * @see https://github.com/google/pybadges/blob/92a92eb92ee18a13f42bfc7a65438df46f8a1a0a/pybadges/badge-template-full.svg#L13-L44 Google pybadges template for gradients and rounded corners.
 *
 * @internal
 */
final class SvgBadgeBuilder
{
    use CannotBeInstantiated;

    private const int DEFAULT_LABEL_WIDTH = 96;

    private const int LABEL_PADDING = 10;

    private const int LABEL_GLYPH_WIDTH = 7;

    private const int NARROW_GLYPH_WIDTH_REDUCTION = 3;

    private const int UPPERCASE_GLYPH_EXTRA_WIDTH = 2;

    private const int WIDE_GLYPH_EXTRA_WIDTH = 4;

    private const int SCORE_WIDTH = 44;

    private const int CENTER_DIVISOR = 2;

    /**
     * Each background must provide at least 4.5:1 contrast with the percentage text.
     *
     * @see https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html
     */
    private const array BACKGROUND_COLORS = [
        PercentageLevel::LOW->value => '#e05d44',
        PercentageLevel::MEDIUM->value => '#dfb317',
        PercentageLevel::HIGH->value => '#4c1',
    ];

    private const string TEMPLATE = <<<'SVG'
        <svg xmlns="http://www.w3.org/2000/svg" width="%4$d" height="20" viewBox="0 0 %4$d 20" role="img" aria-label="%3$s: %1$s">
          <title>%3$s: %1$s</title>
          <clipPath id="%8$s"><rect width="%4$d" height="20" rx="3"/></clipPath>
          <g clip-path="url(#%8$s)">
            <rect width="%5$d" height="20" fill="#555"/>
            <rect x="%5$d" width="%9$d" height="20" fill="%2$s"/>
          </g>
          <g fill="#fff" text-anchor="middle" font-family="Verdana,Geneva,DejaVu Sans,sans-serif" font-size="11">
            <text x="%6$d" y="15" fill="#010101" fill-opacity=".3">%3$s</text>
            <text x="%6$d" y="14">%3$s</text>
            <text x="%7$d" y="14" fill="#111">%1$s</text>
          </g>
        </svg>
        SVG;

    public static function build(
        float $displayedMsi,
        PercentageLevel $scoreLevel,
        string $label,
    ): string {
        // Estimate the width at 11px using narrower and wider glyphs in the badge fonts.
        $labelWidth = $label === SvgBadgeMetric::MSI_LABEL
            ? self::DEFAULT_LABEL_WIDTH
            : self::LABEL_PADDING
                + self::LABEL_GLYPH_WIDTH * mb_strwidth($label, 'UTF-8')
                - self::NARROW_GLYPH_WIDTH_REDUCTION * preg_match_all("/[ !',.:;Iijlt|]/", $label)
                + self::UPPERCASE_GLYPH_EXTRA_WIDTH * preg_match_all('/[A-HKLN-VX-Z]/', $label)
                + self::WIDE_GLYPH_EXTRA_WIDTH * preg_match_all('/[MWmw@%&]|—/', $label);
        $clipId = uniqid('r', more_entropy: true);

        return sprintf(
            self::TEMPLATE,
            $displayedMsi . '%',
            self::BACKGROUND_COLORS[$scoreLevel->value],
            htmlspecialchars($label, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8'),
            $labelWidth + self::SCORE_WIDTH,
            $labelWidth,
            intdiv($labelWidth, self::CENTER_DIVISOR),
            $labelWidth + intdiv(self::SCORE_WIDTH, self::CENTER_DIVISOR),
            $clipId,
            self::SCORE_WIDTH,
        );
    }
}
