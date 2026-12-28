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

namespace Infection\Tests\Reporter;

use function array_map;
use Infection\Framework\Str;
use Infection\Metrics\ResultsCollector;
use Infection\Reporter\BaseTextFileReporter;
use Infection\Reporter\TextFileReporter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TextFileReporter::class)]
#[CoversClass(BaseTextFileReporter::class)]
final class TextFileReporterTest extends TestCase
{
    use CreateMetricsCalculator;
    use LineReporterAssertions;

    #[DataProvider('emptyMetricsProvider')]
    public function test_it_reports_results_in_a_text_file_when_there_is_no_mutation(
        bool $debugVerbosity,
        bool $onlyCoveredMode,
        bool $debugMode,
        string $expectedContents,
    ): void {
        $reporter = new TextFileReporter(
            new ResultsCollector(),
            $debugVerbosity,
            $onlyCoveredMode,
            $debugMode,
        );

        $this->assertReportedContentIs($expectedContents, $reporter);
    }

    #[DataProvider('completeMetricsProvider')]
    public function test_it_reports_results_in_a_text_file_when_there_are_mutations(
        bool $debugVerbosity,
        bool $onlyCoveredMode,
        bool $debugMode,
        string $expectedContents,
    ): void {
        $reporter = new TextFileReporter(
            self::createCompleteResultsCollector(),
            $debugVerbosity,
            $onlyCoveredMode,
            $debugMode,
        );

        $this->assertReportedContentIs($expectedContents, $reporter);
    }

    #[DataProvider('evaluationHistoryProvider')]
    public function test_it_reports_completed_evaluation_attempts(
        bool $debugVerbosity,
        bool $debugMode,
        bool $withTestAttempt,
        string $expected,
    ): void {
        $reporter = new TextFileReporter(
            self::createEvaluationHistoryResultsCollector($withTestAttempt),
            $debugVerbosity,
            onlyCoveredMode: false,
            debugMode: $debugMode,
        );

        $sections = array_map(
            Str::toUnixLineEndings(...),
            $reporter->getLines(),
        );

        $this->assertContains($expected, $sections);
    }

    public static function evaluationHistoryProvider(): iterable
    {
        $prefix = <<<'TXT'
            Escaped mutants:
            ================

            1) src/Foo.php:10    [M] For_ [ID] abc123def456
            TXT;

        $diff = <<<'TXT'


            mutant diff
            TXT;
        $combinedPrefix = $prefix . ' [Evaluation wall time] 1.25s' . $diff;

        yield 'commands, outputs, and timings from both attempts' => [
            true,
            true,
            true,
            $combinedPrefix . <<<'TXT'


                PHPUnit (751ms):
                $ vendor/bin/phpunit
                  PHPUnit output
                  next line

                PHPStan (500ms):
                $ vendor/bin/phpstan
                  PHPStan output
                TXT,
        ];

        yield 'outputs from both attempts without commands' => [
            true,
            false,
            true,
            $combinedPrefix . <<<'TXT'


                PHPUnit (751ms):
                  PHPUnit output
                  next line

                PHPStan (500ms):
                  PHPStan output
                TXT,
        ];

        yield 'commands from both attempts without outputs' => [
            false,
            true,
            true,
            $combinedPrefix . <<<'TXT'


                PHPUnit (751ms):
                $ vendor/bin/phpunit

                PHPStan (500ms):
                $ vendor/bin/phpstan
                TXT,
        ];

        yield 'only the evaluation time excluding queue time is shown when neither flag is enabled' => [false, false, true, $combinedPrefix];

        yield 'a single attempt shows its timing on the mutant line' => [
            true,
            true,
            false,
            $prefix . ' [Evaluation wall time] 500ms' . $diff . <<<'TXT'


                $ vendor/bin/phpstan
                  PHPStan output
                TXT,
        ];
    }

    public static function emptyMetricsProvider(): iterable
    {
        yield 'no debug verbosity; no debug mode' => [
            false,
            false,
            false,
            <<<'TXT'
                Note: Pass `--log-verbosity=all` to log information about killed and errored mutants.
                Note: Pass `--debug` to log test-framework output.

                Escaped mutants:
                ================

                Timed Out mutants:
                ==================

                Skipped mutants:
                ================

                Not Covered mutants:
                ====================

                TXT,
        ];

        yield 'debug verbosity; no debug mode' => [
            true,
            false,
            false,
            <<<'TXT'
                Note: Pass `--debug` to log test-framework output.

                Escaped mutants:
                ================

                Timed Out mutants:
                ==================

                Skipped mutants:
                ================

                Killed by Test Framework mutants:
                =================================

                Killed by Static Analysis mutants:
                ==================================

                Errors mutants:
                ===============

                Syntax Errors mutants:
                ======================

                Not Covered mutants:
                ====================

                TXT,
        ];

        yield 'no debug verbosity; debug mode' => [
            false,
            false,
            true,
            <<<'TXT'
                Note: Pass `--log-verbosity=all` to log information about killed and errored mutants.

                Escaped mutants:
                ================

                Timed Out mutants:
                ==================

                Skipped mutants:
                ================

                Not Covered mutants:
                ====================

                TXT,
        ];

        yield 'debug verbosity; debug mode' => [
            true,
            false,
            true,
            <<<'TXT'
                Escaped mutants:
                ================

                Timed Out mutants:
                ==================

                Skipped mutants:
                ================

                Killed by Test Framework mutants:
                =================================

                Killed by Static Analysis mutants:
                ==================================

                Errors mutants:
                ===============

                Syntax Errors mutants:
                ======================

                Not Covered mutants:
                ====================

                TXT,
        ];

        yield 'no debug verbosity; no debug mode; only covered' => [
            false,
            true,
            false,
            <<<'TXT'
                Note: Pass `--log-verbosity=all` to log information about killed and errored mutants.
                Note: Pass `--debug` to log test-framework output.

                Escaped mutants:
                ================

                Timed Out mutants:
                ==================

                Skipped mutants:
                ================

                TXT,
        ];

        yield 'debug verbosity; no debug mode; only covered' => [
            true,
            true,
            false,
            <<<'TXT'
                Note: Pass `--debug` to log test-framework output.

                Escaped mutants:
                ================

                Timed Out mutants:
                ==================

                Skipped mutants:
                ================

                Killed by Test Framework mutants:
                =================================

                Killed by Static Analysis mutants:
                ==================================

                Errors mutants:
                ===============

                Syntax Errors mutants:
                ======================

                TXT,
        ];

        yield 'no debug verbosity; debug mode; only covered' => [
            false,
            true,
            true,
            <<<'TXT'
                Note: Pass `--log-verbosity=all` to log information about killed and errored mutants.

                Escaped mutants:
                ================

                Timed Out mutants:
                ==================

                Skipped mutants:
                ================

                TXT,
        ];

        yield 'debug verbosity; debug mode; only covered' => [
            true,
            true,
            true,
            <<<'TXT'
                Escaped mutants:
                ================

                Timed Out mutants:
                ==================

                Skipped mutants:
                ================

                Killed by Test Framework mutants:
                =================================

                Killed by Static Analysis mutants:
                ==================================

                Errors mutants:
                ===============

                Syntax Errors mutants:
                ======================

                TXT,
        ];
    }

    public static function completeMetricsProvider(): iterable
    {
        yield 'no debug verbosity; no debug mode' => [
            false,
            false,
            false,
            <<<'TXT'
                Note: Pass `--log-verbosity=all` to log information about killed and errored mutants.
                Note: Pass `--debug` to log test-framework output.

                Escaped mutants:
                ================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'escaped#1';


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'escaped#0';


                Timed Out mutants:
                ==================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'timedOut#1';


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'timedOut#0';


                Skipped mutants:
                ================

                1) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'skipped#0';


                2) foo/bar:10    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'skipped#1';


                Not Covered mutants:
                ====================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'notCovered#1';


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'notCovered#0';

                TXT,
        ];

        yield 'debug verbosity; no debug mode' => [
            true,
            false,
            false,
            <<<'TXT'
                Note: Pass `--debug` to log test-framework output.

                Escaped mutants:
                ================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'escaped#1';

                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'escaped#0';

                  process output


                Timed Out mutants:
                ==================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'timedOut#1';

                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'timedOut#0';

                  process output


                Skipped mutants:
                ================

                1) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'skipped#0';

                  process output


                2) foo/bar:10    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'skipped#1';

                  process output


                Killed by Test Framework mutants:
                =================================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'killed#1';

                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'killed#0';

                  process output


                Killed by Static Analysis mutants:
                ==================================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'killed by SA#0';

                  process output


                Errors mutants:
                ===============

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'error#1';

                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'error#0';

                  process output


                Syntax Errors mutants:
                ======================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'syntaxError#1';

                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'syntaxError#0';

                  process output


                Not Covered mutants:
                ====================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'notCovered#1';

                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'notCovered#0';

                  process output

                TXT,
        ];

        yield 'no debug verbosity; debug mode' => [
            false,
            false,
            true,
            <<<'TXT'
                Note: Pass `--log-verbosity=all` to log information about killed and errored mutants.

                Escaped mutants:
                ================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'escaped#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'escaped#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"


                Timed Out mutants:
                ==================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'timedOut#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'timedOut#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"


                Skipped mutants:
                ================

                1) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'skipped#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"


                2) foo/bar:10    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'skipped#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"


                Not Covered mutants:
                ====================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'notCovered#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'notCovered#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"

                TXT,
        ];

        yield 'debug verbosity; debug mode' => [
            true,
            false,
            true,
            <<<'TXT'
                Escaped mutants:
                ================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'escaped#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'escaped#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                Timed Out mutants:
                ==================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'timedOut#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'timedOut#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                Skipped mutants:
                ================

                1) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'skipped#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                2) foo/bar:10    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'skipped#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                Killed by Test Framework mutants:
                =================================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'killed#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'killed#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                Killed by Static Analysis mutants:
                ==================================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'killed by SA#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                Errors mutants:
                ===============

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'error#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'error#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                Syntax Errors mutants:
                ======================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'syntaxError#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'syntaxError#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                Not Covered mutants:
                ====================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'notCovered#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'notCovered#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output

                TXT,
        ];

        yield 'no debug verbosity; no debug mode; only covered' => [
            false,
            true,
            false,
            <<<'TXT'
                Note: Pass `--log-verbosity=all` to log information about killed and errored mutants.
                Note: Pass `--debug` to log test-framework output.

                Escaped mutants:
                ================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'escaped#1';


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'escaped#0';


                Timed Out mutants:
                ==================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'timedOut#1';


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'timedOut#0';


                Skipped mutants:
                ================

                1) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'skipped#0';


                2) foo/bar:10    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'skipped#1';

                TXT,
        ];

        yield 'debug verbosity; no debug mode; only covered' => [
            true,
            true,
            false,
            <<<'TXT'
                Note: Pass `--debug` to log test-framework output.

                Escaped mutants:
                ================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'escaped#1';

                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'escaped#0';

                  process output


                Timed Out mutants:
                ==================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'timedOut#1';

                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'timedOut#0';

                  process output


                Skipped mutants:
                ================

                1) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'skipped#0';

                  process output


                2) foo/bar:10    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'skipped#1';

                  process output


                Killed by Test Framework mutants:
                =================================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'killed#1';

                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'killed#0';

                  process output


                Killed by Static Analysis mutants:
                ==================================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'killed by SA#0';

                  process output


                Errors mutants:
                ===============

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'error#1';

                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'error#0';

                  process output


                Syntax Errors mutants:
                ======================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'syntaxError#1';

                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'syntaxError#0';

                  process output

                TXT,
        ];

        yield 'no debug verbosity; debug mode; only covered' => [
            false,
            true,
            true,
            <<<'TXT'
                Note: Pass `--log-verbosity=all` to log information about killed and errored mutants.

                Escaped mutants:
                ================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'escaped#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'escaped#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"


                Timed Out mutants:
                ==================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'timedOut#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'timedOut#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"


                Skipped mutants:
                ================

                1) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'skipped#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"


                2) foo/bar:10    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'skipped#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"

                TXT,
        ];

        yield 'debug verbosity; debug mode; only covered' => [
            true,
            true,
            true,
            <<<'TXT'
                Escaped mutants:
                ================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'escaped#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'escaped#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                Timed Out mutants:
                ==================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'timedOut#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'timedOut#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                Skipped mutants:
                ================

                1) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'skipped#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                2) foo/bar:10    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'skipped#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                Killed by Test Framework mutants:
                =================================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'killed#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'killed#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                Killed by Static Analysis mutants:
                ==================================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'killed by SA#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                Errors mutants:
                ===============

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'error#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'error#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                Syntax Errors mutants:
                ======================

                1) foo/bar:9    [M] PregQuote [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'syntaxError#1';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output


                2) foo/bar:10    [M] For_ [ID] a1b2c3

                --- Original
                +++ New
                @@ @@

                - echo 'original';
                + echo 'syntaxError#0';

                $ bin/phpunit --configuration infection-tmp-phpunit.xml --filter "tests/Acme/FooTest.php"
                  process output

                TXT,
        ];
    }
}
