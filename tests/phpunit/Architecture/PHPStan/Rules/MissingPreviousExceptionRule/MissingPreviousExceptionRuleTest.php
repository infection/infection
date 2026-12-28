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

namespace Infection\Tests\Architecture\PHPStan\Rules;

use Infection\Tests\Architecture\PHPStan\Parser\CaughtExceptionVisitor;
use Override;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * @extends RuleTestCase<MissingPreviousExceptionRule>
 */
#[CoversClass(MissingPreviousExceptionRule::class)]
#[CoversClass(CaughtExceptionVisitor::class)]
final class MissingPreviousExceptionRuleTest extends RuleTestCase
{
    #[Override]
    public static function getAdditionalConfigFiles(): array
    {
        return [
            ...parent::getAdditionalConfigFiles(),
            __DIR__ . '/../../../../../../devTools/phpstan-visitors.neon',
        ];
    }

    public function test_it_reports_throws_that_discard_the_caught_exception(): void
    {
        $this->analyse(
            [__DIR__ . '/Fixtures/Source/exceptions.php.fixture'],
            [
                ['Pass the caught exception as the previous exception.', 8],
                ['Pass the caught exception as the previous exception.', 11],
                ['Pass the caught exception as the previous exception.', 14],
                ['Pass the caught exception as the previous exception.', 52],
                ['Pass the caught exception as the previous exception.', 56],
            ],
        );
    }

    public function test_it_checks_the_previous_argument_of_each_throw(): void
    {
        require_once __DIR__ . '/Fixtures/Source/arguments.php.fixture';

        $message = 'Pass the caught exception as the previous exception.';

        $this->analyse(
            [__DIR__ . '/Fixtures/Source/arguments.php.fixture'],
            [
                [$message, 22],
                [$message, 23],
                [$message, 24],
                [$message, 27],
                [$message, 28],
                [$message, 29],
                [$message, 30],
                [$message, 33],
                [$message, 34],
                [$message, 36],
            ],
        );
    }

    public function test_it_ignores_throws_outside_the_source_directory(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/outside.php.fixture'], []);
    }

    #[Override]
    protected function getRule(): MissingPreviousExceptionRule
    {
        return new MissingPreviousExceptionRule(__DIR__ . '/Fixtures/Source', self::createReflectionProvider());
    }
}
