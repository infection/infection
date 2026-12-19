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

use Override;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * @extends RuleTestCase<DirectTimeFunctionCallableRule>
 */
#[CoversClass(DirectTimeFunctionCallableRule::class)]
#[UsesClass(DirectTimeFunctionRule::class)]
final class DirectTimeFunctionCallableRuleTest extends RuleTestCase
{
    public function test_it_reports_first_class_time_function_callables_in_source_code(): void
    {
        $this->analyse(
            files: [__DIR__ . '/Fixtures/Source/time-functions.php.fixture'],
            expectedErrors: [
                ['Inject a clock instead of using usleep().', 15],
                ['Inject a clock instead of using microtime().', 16],
            ],
        );
    }

    public function test_it_ignores_callables_outside_source_code(): void
    {
        $this->analyse(
            files: [__DIR__ . '/Fixtures/SourceOutside/time-functions.php.fixture'],
            expectedErrors: [],
        );
    }

    #[Override]
    protected function getRule(): DirectTimeFunctionCallableRule
    {
        $functionRule = new DirectTimeFunctionRule(
            __DIR__ . '/Fixtures/Source',
            self::createReflectionProvider(),
        );

        return new DirectTimeFunctionCallableRule($functionRule);
    }
}
