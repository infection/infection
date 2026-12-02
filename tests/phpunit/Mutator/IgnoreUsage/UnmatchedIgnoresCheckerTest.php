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

namespace Infection\Tests\Mutator\IgnoreUsage;

use Generator;
use function get_object_vars;
use Infection\Console\ConsoleOutput;
use Infection\Mutator\IgnoreUsage\IgnoreUsageTracker;
use Infection\Mutator\IgnoreUsage\UnmatchedIgnoresChecker;
use Infection\Mutator\IgnoreUsage\UnmatchedIgnoresFound;
use Infection\Mutator\MutatorResolver;
use function json_decode;
use const JSON_THROW_ON_ERROR;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(UnmatchedIgnoresChecker::class)]
final class UnmatchedIgnoresCheckerTest extends TestCase
{
    private const string CONFIGURATION = <<<'JSON'
        {
            "global-ignore": ["App\\Global"],
            "global-ignoreSourceCodeByRegex": ["legacy.*"],
            "@boolean": {
                "ignore": ["App\\Boolean"]
            },
            "FalseValue": {
                "ignore": ["App\\Used", "App\\Removed"],
                "ignoreSourceCodeByRegex": ["used.*"]
            }
        }
        JSON;

    public function test_it_does_nothing_when_the_tracking_is_disabled(): void
    {
        $consoleOutput = $this->createMock(ConsoleOutput::class);
        $consoleOutput->expects($this->never())->method('logUnmatchedIgnores');

        $checker = $this->createChecker(
            new IgnoreUsageTracker(enabled: false),
            $consoleOutput,
            UnmatchedIgnoresChecker::MODE_FAIL,
        );

        $checker->check();
    }

    public function test_it_does_nothing_when_every_ignore_matched(): void
    {
        $tracker = self::createTrackerWithEveryIgnoreMatched();

        $consoleOutput = $this->createMock(ConsoleOutput::class);
        $consoleOutput->expects($this->never())->method('logUnmatchedIgnores');

        $this->createChecker($tracker, $consoleOutput, UnmatchedIgnoresChecker::MODE_FAIL)->check();
    }

    public function test_it_reports_the_unmatched_ignores(): void
    {
        $tracker = new IgnoreUsageTracker(enabled: true);
        $tracker->matchPattern(IgnoreUsageTracker::IGNORE_SETTING, 'FalseValue', 'App\Used');
        $tracker->matchPattern(IgnoreUsageTracker::IGNORE_SOURCE_CODE_BY_REGEX_SETTING, 'FalseValue', 'used.*');
        // A profile pattern is used if it matched for any mutator of the profile.
        $tracker->matchPattern(IgnoreUsageTracker::IGNORE_SETTING, 'TrueValue', 'App\Boolean');
        $tracker->declareAnnotation('/project/src/Foo.php', 5, '@infection-ignore TrueValue');

        $consoleOutput = $this->createMock(ConsoleOutput::class);
        $consoleOutput
            ->expects($this->once())
            ->method('logUnmatchedIgnores')
            ->with([
                'infection.json5: mutators.global-ignore: "App\Global" matched no mutations.',
                'infection.json5: mutators.global-ignoreSourceCodeByRegex: "legacy.*" matched no mutations.',
                'infection.json5: mutators.FalseValue.ignore: "App\Removed" matched no mutations.',
                'src/Foo.php:5: @infection-ignore TrueValue matched no mutations.',
            ])
        ;

        $this->createChecker($tracker, $consoleOutput, UnmatchedIgnoresChecker::MODE_WARN)->check();
    }

    public function test_it_fails_the_run_in_fail_mode(): void
    {
        $tracker = self::createTrackerWithEveryIgnoreMatched();
        $tracker->declareAnnotation('/project/src/Foo.php', 3, '@infection-ignore-all');

        $consoleOutput = $this->createMock(ConsoleOutput::class);
        $consoleOutput
            ->expects($this->once())
            ->method('logUnmatchedIgnores')
            ->with(['src/Foo.php:3: @infection-ignore-all matched no mutations.'])
        ;

        $this->expectException(UnmatchedIgnoresFound::class);

        $this->createChecker($tracker, $consoleOutput, UnmatchedIgnoresChecker::MODE_FAIL)->check();
    }

    public function test_it_reports_every_unmatched_annotation(): void
    {
        $tracker = self::createTrackerWithEveryIgnoreMatched();
        $tracker->declareAnnotation('/project/src/Foo.php', 3, '@infection-ignore-all');
        $tracker->declareAnnotation('/project/src/Bar.php', 7, '@infection-ignore TrueValue');

        $consoleOutput = $this->createMock(ConsoleOutput::class);
        $consoleOutput
            ->expects($this->once())
            ->method('logUnmatchedIgnores')
            ->with([
                'src/Foo.php:3: @infection-ignore-all matched no mutations.',
                'src/Bar.php:7: @infection-ignore TrueValue matched no mutations.',
            ])
        ;

        $this->createChecker($tracker, $consoleOutput, UnmatchedIgnoresChecker::MODE_WARN)->check();
    }

    public function test_a_mutator_pattern_only_counts_the_matches_of_that_mutator(): void
    {
        $tracker = new IgnoreUsageTracker(enabled: true);
        // The pattern is configured for TrueValue: a match for another enabled mutator does not count.
        $tracker->matchPattern(IgnoreUsageTracker::IGNORE_SETTING, 'FalseValue', 'Foo');

        $consoleOutput = $this->createMock(ConsoleOutput::class);
        $consoleOutput
            ->expects($this->once())
            ->method('logUnmatchedIgnores')
            ->with(['infection.json5: mutators.TrueValue.ignore: "Foo" matched no mutations.'])
        ;

        $this->createChecker(
            $tracker,
            $consoleOutput,
            UnmatchedIgnoresChecker::MODE_WARN,
            '{"TrueValue": {"ignore": ["Foo"]}}',
        )->check();
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('mutatorSettingsProvider')]
    public function test_it_reports_each_setting_of_a_mutator(string $configuration, array $expected): void
    {
        $consoleOutput = $this->createMock(ConsoleOutput::class);
        $consoleOutput
            ->expects($this->once())
            ->method('logUnmatchedIgnores')
            ->with($expected)
        ;

        $this->createChecker(
            new IgnoreUsageTracker(enabled: true),
            $consoleOutput,
            UnmatchedIgnoresChecker::MODE_WARN,
            $configuration,
        )->check();
    }

    public static function mutatorSettingsProvider(): Generator
    {
        yield 'both settings' => [
            '{"TrueValue": {"ignore": ["Foo"], "ignoreSourceCodeByRegex": ["foo.*"]}}',
            [
                'infection.json5: mutators.TrueValue.ignore: "Foo" matched no mutations.',
                'infection.json5: mutators.TrueValue.ignoreSourceCodeByRegex: "foo.*" matched no mutations.',
            ],
        ];

        yield 'only the regex setting' => [
            '{"TrueValue": {"ignoreSourceCodeByRegex": ["foo.*"]}}',
            ['infection.json5: mutators.TrueValue.ignoreSourceCodeByRegex: "foo.*" matched no mutations.'],
        ];
    }

    private function createChecker(
        IgnoreUsageTracker $tracker,
        ConsoleOutput $consoleOutput,
        string $mode,
        string $configuration = self::CONFIGURATION,
    ): UnmatchedIgnoresChecker {
        /** @var stdClass $decodedConfiguration */
        $decodedConfiguration = json_decode($configuration, flags: JSON_THROW_ON_ERROR);

        /** @var array<string, mixed> $mutators */
        $mutators = get_object_vars($decodedConfiguration);

        return new UnmatchedIgnoresChecker(
            $tracker,
            $consoleOutput,
            new MutatorResolver(),
            $mutators,
            ['FalseValue', 'TrueValue'],
            '/project/infection.json5',
            '/project',
            $mode,
        );
    }

    private static function createTrackerWithEveryIgnoreMatched(): IgnoreUsageTracker
    {
        $tracker = new IgnoreUsageTracker(enabled: true);
        $tracker->matchPattern(IgnoreUsageTracker::IGNORE_SETTING, 'TrueValue', 'App\Global');
        $tracker->matchPattern(IgnoreUsageTracker::IGNORE_SOURCE_CODE_BY_REGEX_SETTING, 'FalseValue', 'legacy.*');
        $tracker->matchPattern(IgnoreUsageTracker::IGNORE_SETTING, 'FalseValue', 'App\Boolean');
        $tracker->matchPattern(IgnoreUsageTracker::IGNORE_SETTING, 'FalseValue', 'App\Used');
        $tracker->matchPattern(IgnoreUsageTracker::IGNORE_SETTING, 'FalseValue', 'App\Removed');
        $tracker->matchPattern(IgnoreUsageTracker::IGNORE_SOURCE_CODE_BY_REGEX_SETTING, 'FalseValue', 'used.*');

        return $tracker;
    }
}
