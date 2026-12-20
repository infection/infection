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

namespace Infection\Mutant;

use function array_udiff;
use function array_values;

/**
 * @internal
 */
enum DetectionStatus: string
{
    case KILLED_BY_TESTS = 'killed by tests';
    case KILLED_BY_STATIC_ANALYSIS = 'killed by SA';
    case ESCAPED = 'escaped';
    case ERROR = 'error';
    case TIMED_OUT = 'timed out';
    case SKIPPED = 'skipped';
    case SYNTAX_ERROR = 'syntax error';
    case NOT_COVERED = 'not covered';
    case IGNORED = 'ignored';

    /**
     * @return list<DetectionStatus>
     */
    public static function getCasesExcluding(DetectionStatus ...$excluded): array
    {
        return array_values(
            array_udiff(
                DetectionStatus::cases(),
                $excluded,
                // Equivalent mutation: only equality matters to array_udiff(), not the order.
                // @infection-ignore Spaceship
                static fn (DetectionStatus $left, DetectionStatus $right): int => $left->value <=> $right->value,
            ),
        );
    }

    /**
     * @return array<key-of<self>, self>
     */
    public static function getIndexedCases(): array
    {
        $indexedCases = [];

        foreach (self::cases() as $case) {
            $indexedCases[$case->name] = $case;
        }

        return $indexedCases;
    }
}
