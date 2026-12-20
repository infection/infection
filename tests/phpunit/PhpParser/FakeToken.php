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

namespace Infection\Tests\PhpParser;

use Infection\Tests\UnsupportedMethod;
use Override;
use PhpParser\Token;

final class FakeToken extends Token
{
    #[Override]
    public function __toString(): string
    {
        throw UnsupportedMethod::method(self::class, __FUNCTION__);
    }

    public static function create(): self
    {
        return new self(
            3_14159265359,
            '<should not be used!>',
            0,
            0,
        );
    }

    #[Override]
    public function getTokenName(): ?string
    {
        throw UnsupportedMethod::method(self::class, __FUNCTION__);
    }

    /**
     * @param int|string|(int|string)[] $kind
     */
    #[Override]
    public function is($kind): bool
    {
        throw UnsupportedMethod::method(self::class, __FUNCTION__);
    }

    #[Override]
    public function isIgnorable(): bool
    {
        throw UnsupportedMethod::method(self::class, __FUNCTION__);
    }

    #[Override]
    public static function tokenize(string $code, int $flags = 0): array
    {
        throw UnsupportedMethod::method(self::class, __FUNCTION__);
    }

    #[Override]
    public function getEndPos(): int
    {
        throw UnsupportedMethod::method(self::class, __FUNCTION__);
    }

    #[Override]
    public function getEndLine(): int
    {
        throw UnsupportedMethod::method(self::class, __FUNCTION__);
    }
}
