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

namespace Infection\Tests\Command\Option;

use Infection\Command\Option\MapSourceClassToTestOption;
use Infection\TestFramework\MapSourceClassToTestStrategy;
use Infection\Tests\Command\CommandOptionTestCase;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Console\Input\StringInput;

#[CoversClass(MapSourceClassToTestOption::class)]
final class MapSourceClassToTestOptionTest extends CommandOptionTestCase
{
    #[Override]
    public static function optionProvider(): iterable
    {
        yield 'no option' => [
            new StringInput(''),
            null,
        ];

        yield 'no value' => [
            new StringInput('--map-source-class-to-test'),
            MapSourceClassToTestStrategy::SIMPLE,
        ];

        yield 'nominal' => [
            new StringInput('--map-source-class-to-test=simple'),
            MapSourceClassToTestStrategy::SIMPLE,
        ];

        yield 'invalid value' => [
            new StringInput('--map-source-class-to-test=NotValid'),
            new InvalidArgumentException(
                'Cannot pass "NotValid" to "--map-source-class-to-test": only "simple" or no argument is supported',
            ),
        ];

        yield 'invalid value with a percent sign (sprintf message corruption)' => [
            new StringInput('--map-source-class-to-test=80%'),
            new InvalidArgumentException(
                'Cannot pass "80%" to "--map-source-class-to-test": only "simple" or no argument is supported',
            ),
        ];

        yield 'invalid value with a conversion specification (sprintf message corruption)' => [
            new StringInput('--map-source-class-to-test=80%s'),
            new InvalidArgumentException(
                'Cannot pass "80%s" to "--map-source-class-to-test": only "simple" or no argument is supported',
            ),
        ];

        yield 'invalid value with an escaped percent sign (sprintf message corruption)' => [
            new StringInput('--map-source-class-to-test=80%%'),
            new InvalidArgumentException(
                'Cannot pass "80%%" to "--map-source-class-to-test": only "simple" or no argument is supported',
            ),
        ];
    }

    #[Override]
    protected function getOptionClassName(): string
    {
        return MapSourceClassToTestOption::class;
    }
}
