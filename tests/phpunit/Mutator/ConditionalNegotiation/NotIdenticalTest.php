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

namespace Infection\Tests\Mutator\ConditionalNegotiation;

use Infection\Mutator\ConditionalNegotiation\NotIdentical;
use Infection\Testing\BaseMutatorTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(NotIdentical::class)]
final class NotIdenticalTest extends BaseMutatorTestCase
{
    /**
     * @param string|string[]|null $expected
     */
    #[DataProvider('mutationsProvider')]
    public function test_it_can_mutate(string $input, string|array|null $expected = [], bool $allowInvalidCode = false): void
    {
        $this->assertMutatesInput($input, $expected, allowInvalidCode: $allowInvalidCode);
    }

    public static function mutationsProvider(): iterable
    {
        yield 'It mutates strict comparison' => [
            self::wrapCodeInMethod(
                <<<'PHP'
                    1 !== 1;
                    PHP,
            ),
            self::wrapCodeInMethod(
                <<<'PHP'
                    1 === 1;
                    PHP,
            ),
        ];

        yield 'It does not mutate not strict comparison' => [
            self::wrapCodeInMethod(
                <<<'PHP'
                    1 != 1;
                    PHP,
            ),
        ];

        yield 'It does not mutate normal comparison' => [
            self::wrapCodeInMethod(
                <<<'PHP'
                    1 === 1;
                    PHP,
            ),
        ];

        yield 'It does not mutate inside ternary to prevent overlap with TernaryMutator' => [
            self::wrapCodeInMethod(
                <<<'PHP'
                    $x !== false ? 'yes' : 'no';
                    PHP,
            ),
        ];

        // https://github.com/nikic/PHP-Parser/issues/1119
        yield 'It DOES NOT keep the parentheses of compared comparisons due to a PHP-Parser bug' => [
            self::wrapCodeInMethod(
                <<<'PHP'
                    (null === $a) !== (null === $b);
                    PHP,
            ),
            self::wrapCodeInMethod( // Should be: (null === $a) === (null === $b);
                <<<'PHP'
                    null === $a === null === $b;
                    PHP,
            ),
            'allowInvalidCode' => true,
        ];

        // https://github.com/nikic/PHP-Parser/issues/1119
        yield 'It DOES NOT keep the parentheses of a compared assignment due to a PHP-Parser bug' => [
            self::wrapCodeInMethod(
                <<<'PHP'
                    while (($row = $result->fetch()) !== false) {
                    }
                    PHP,
            ),
            self::wrapCodeInMethod( // Should be: while (($row = $result->fetch()) === false) {
                <<<'PHP'
                    while ($row = $result->fetch() === false) {
                    }
                    PHP,
            ),
        ];
    }
}
