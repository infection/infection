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

namespace Infection\Tests\Command;

use Infection\Command\RunCommand;
use Infection\Command\RunCommandHelper;
use Infection\Container\Container;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\InputInterface;

#[CoversClass(RunCommandHelper::class)]
final class RunCommandHelperTest extends TestCase
{
    private InputInterface&MockObject $inputMock;

    #[Override]
    protected function setUp(): void
    {
        $this->inputMock = $this->createMock(InputInterface::class);
    }

    #[DataProvider('providesUsesGitHubLogger')]
    public function test_it_uses_github_logger(bool|InvalidArgumentException|null $expected, mixed $optionValue): void
    {
        $this->inputMock->expects($this->once())
            ->method('getOption')
            ->with(RunCommand::OPTION_LOGGER_GITHUB)
            ->willReturn($optionValue)
        ;

        $commandHelper = new RunCommandHelper($this->inputMock);

        if ($expected instanceof InvalidArgumentException) {
            $this->expectExceptionObject($expected);
        }

        $actual = $commandHelper->getUseGitHubLogger();

        if (!$expected instanceof InvalidArgumentException) {
            $this->assertSame($expected, $actual);
        }
    }

    public static function providesUsesGitHubLogger(): iterable
    {
        yield [null, false];

        yield [true, null];

        yield [true, 'true'];

        yield [false, 'false'];

        yield 'invalid value with a percent sign (sprintf message corruption)' => [
            new InvalidArgumentException('Cannot pass "80%" to "--logger-github": only "true", "false" or no argument is supported'),
            '80%',
        ];

        yield 'invalid value with a conversion specification (sprintf message corruption)' => [
            new InvalidArgumentException('Cannot pass "80%s" to "--logger-github": only "true", "false" or no argument is supported'),
            '80%s',
        ];

        yield 'invalid value with an escaped percent sign (sprintf message corruption)' => [
            new InvalidArgumentException('Cannot pass "80%%" to "--logger-github": only "true", "false" or no argument is supported'),
            '80%%',
        ];
    }

    #[DataProvider('providesDotsPerRow')]
    public function test_dots_per_row_from_option(string|int|InvalidArgumentException|null $expected, mixed $optionValue): void
    {
        $this->inputMock->expects($this->once())
            ->method('getOption')
            ->with(RunCommand::OPTION_DOTS_PER_ROW)
            ->willReturn($optionValue)
        ;

        $commandHelper = new RunCommandHelper($this->inputMock);

        if ($expected instanceof InvalidArgumentException) {
            $this->expectExceptionObject($expected);
        }

        $actual = $commandHelper->getDotsPerRow();

        if (!$expected instanceof InvalidArgumentException) {
            $this->assertSame($expected, $actual);
        }
    }

    public static function providesDotsPerRow(): iterable
    {
        yield 'not provided' => [null, null];

        yield 'provided as numeric string' => [20, '20'];

        yield 'provided as max' => ['max', 'max'];

        yield 'provided as negative integer string' => [
            new InvalidArgumentException('The value of option `--dots-per-row` must be a positive integer or string "max". "-1" provided.'),
            '-1',
        ];

        yield 'provided as float string' => [
            new InvalidArgumentException('The value of option `--dots-per-row` must be a positive integer or string "max". "1.5" provided.'),
            '1.5',
        ];

        yield 'provided as random string' => [
            new InvalidArgumentException('The value of option `--dots-per-row` must be a positive integer or string "max". "foo" provided.'),
            'foo',
        ];

        yield 'invalid value with a percent sign (sprintf message corruption)' => [
            new InvalidArgumentException('The value of option `--dots-per-row` must be a positive integer or string "max". "80%" provided.'),
            '80%',
        ];

        yield 'invalid value with a conversion specification (sprintf message corruption)' => [
            new InvalidArgumentException('The value of option `--dots-per-row` must be a positive integer or string "max". "80%s" provided.'),
            '80%s',
        ];

        yield 'invalid value with an escaped percent sign (sprintf message corruption)' => [
            new InvalidArgumentException('The value of option `--dots-per-row` must be a positive integer or string "max". "80%%" provided.'),
            '80%%',
        ];

        yield 'provided as empty string' => [
            new InvalidArgumentException('The value of option `--dots-per-row` must be a positive integer or string "max". "" provided.'),
            '',
        ];
    }

    #[DataProvider('providesNumberOfShownMutations')]
    public function test_it_returns_number_of_shown_mutations(int|InvalidArgumentException|null $expected, mixed $optionValue): void
    {
        $this->inputMock->expects($this->once())
            ->method('getOption')
            ->with(RunCommand::OPTION_SHOW_MUTATIONS)
            ->willReturn($optionValue)
        ;

        $commandHelper = new RunCommandHelper($this->inputMock);

        if ($expected instanceof InvalidArgumentException) {
            $this->expectExceptionObject($expected);
        }

        $actual = $commandHelper->getNumberOfShownMutations();

        if (!$expected instanceof InvalidArgumentException) {
            $this->assertSame($expected, $actual);
        }
    }

    public static function providesNumberOfShownMutations(): iterable
    {
        yield [Container::DEFAULT_SHOW_MUTATIONS, null];

        yield [5, '5'];

        yield [null, 'max'];

        yield 'invalid value with a percent sign (sprintf message corruption)' => [
            new InvalidArgumentException('The value of option `--show-mutations` must be of type integer or string "max". String "80%" provided.'),
            '80%',
        ];

        yield 'invalid value with a conversion specification (sprintf message corruption)' => [
            new InvalidArgumentException('The value of option `--show-mutations` must be of type integer or string "max". String "80%s" provided.'),
            '80%s',
        ];

        yield 'invalid value with an escaped percent sign (sprintf message corruption)' => [
            new InvalidArgumentException('The value of option `--show-mutations` must be of type integer or string "max". String "80%%" provided.'),
            '80%%',
        ];
    }

    #[DataProvider('providesIgnoreMsiWithNoMutations')]
    public function test_it_returns_ignore_msi_with_no_mutations(?bool $expected, mixed $optionValue): void
    {
        $this->inputMock->expects($this->once())
            ->method('getOption')
            ->with(RunCommand::OPTION_IGNORE_MSI_WITH_NO_MUTATIONS)
            ->willReturn($optionValue)
        ;

        $commandHelper = new RunCommandHelper($this->inputMock);
        $this->assertSame($expected, $commandHelper->getIgnoreMsiWithNoMutations());
    }

    public static function providesIgnoreMsiWithNoMutations(): iterable
    {
        yield 'not provided' => [null, RunCommand::OPTION_VALUE_NOT_PROVIDED];

        yield 'provided without value' => [true, null];

        yield 'provided with value 1' => [true, '1'];

        yield 'provided with value true' => [true, 'true'];
    }

    #[DataProvider('providesTimeoutsAsEscaped')]
    public function test_it_returns_timeouts_as_escaped(bool $expected, mixed $optionValue): void
    {
        $this->inputMock->expects($this->once())
            ->method('getOption')
            ->with(RunCommand::OPTION_WITH_TIMEOUTS)
            ->willReturn($optionValue)
        ;

        $commandHelper = new RunCommandHelper($this->inputMock);
        $this->assertSame($expected, $commandHelper->getTimeoutsAsEscaped());
    }

    public static function providesTimeoutsAsEscaped(): iterable
    {
        yield 'not provided (VALUE_NONE returns false)' => [false, false];

        yield 'provided (VALUE_NONE returns true)' => [true, true];
    }

    #[DataProvider('providesMaxTimeouts')]
    public function test_it_returns_max_timeouts(int|InvalidArgumentException|null $expected, mixed $optionValue): void
    {
        $this->inputMock->expects($this->once())
            ->method('getOption')
            ->with(RunCommand::OPTION_MAX_TIMEOUTS)
            ->willReturn($optionValue)
        ;

        $commandHelper = new RunCommandHelper($this->inputMock);

        if ($expected instanceof InvalidArgumentException) {
            $this->expectExceptionObject($expected);
        }

        $actual = $commandHelper->getMaxTimeouts();

        if (!$expected instanceof InvalidArgumentException) {
            $this->assertSame($expected, $actual);
        }
    }

    public static function providesMaxTimeouts(): iterable
    {
        yield 'not provided' => [null, null];

        yield 'provided as string 5' => [5, '5'];

        yield 'provided as string 0' => [0, '0'];

        yield 'provided as string 100' => [100, '100'];

        yield 'provided as negative integer string' => [
            new InvalidArgumentException('The value of option `--max-timeouts` must be a non-negative integer. "-5" provided.'),
            '-5',
        ];

        yield 'provided as float string' => [
            new InvalidArgumentException('The value of option `--max-timeouts` must be a non-negative integer. "1.9" provided.'),
            '1.9',
        ];

        yield 'provided as random string' => [
            new InvalidArgumentException('The value of option `--max-timeouts` must be a non-negative integer. "foo" provided.'),
            'foo',
        ];

        yield 'provided as empty string' => [
            new InvalidArgumentException('The value of option `--max-timeouts` must be a non-negative integer. "" provided.'),
            '',
        ];

        yield 'provided as string with a percent sign' => [
            new InvalidArgumentException('The value of option `--max-timeouts` must be a non-negative integer. "5%" provided.'),
            '5%',
        ];

        yield 'provided as number with a unit' => [
            new InvalidArgumentException('The value of option `--max-timeouts` must be a non-negative integer. "10s" provided.'),
            '10s',
        ];
    }

    #[DataProvider('providesStopAfterEscapes')]
    public function test_it_returns_the_number_of_escaped_mutants_to_stop_after(
        int|InvalidArgumentException|null $expected,
        bool $stopOnEscape,
        ?string $stopOnEscapes,
    ): void {
        $this->inputMock->expects($this->exactly(2))
            ->method('getOption')
            ->willReturnMap([
                [RunCommand::OPTION_STOP_ON_ESCAPE, $stopOnEscape],
                [RunCommand::OPTION_STOP_ON_ESCAPES, $stopOnEscapes],
            ])
        ;

        $commandHelper = new RunCommandHelper($this->inputMock);

        if ($expected instanceof InvalidArgumentException) {
            $this->expectExceptionObject($expected);
        }

        $actual = $commandHelper->getStopAfterEscapes();

        if (!$expected instanceof InvalidArgumentException) {
            $this->assertSame($expected, $actual);
        }
    }

    public static function providesStopAfterEscapes(): iterable
    {
        yield 'not provided' => [null, false, null];

        yield '--stop-on-escape' => [1, true, null];

        yield '--stop-on-escapes=1' => [1, false, '1'];

        yield '--stop-on-escapes=10' => [10, false, '10'];

        yield '--stop-on-escape and --stop-on-escapes=10' => [
            new InvalidArgumentException('The options `--stop-on-escape` and `--stop-on-escapes` cannot be used together.'),
            true,
            '10',
        ];

        yield '--stop-on-escapes=0' => [
            new InvalidArgumentException('The value of option `--stop-on-escapes` must be a positive integer. "0" provided.'),
            false,
            '0',
        ];

        yield '--stop-on-escapes=-5' => [
            new InvalidArgumentException('The value of option `--stop-on-escapes` must be a positive integer. "-5" provided.'),
            false,
            '-5',
        ];

        yield '--stop-on-escapes=1.9' => [
            new InvalidArgumentException('The value of option `--stop-on-escapes` must be a positive integer. "1.9" provided.'),
            false,
            '1.9',
        ];

        yield '--stop-on-escapes=foo' => [
            new InvalidArgumentException('The value of option `--stop-on-escapes` must be a positive integer. "foo" provided.'),
            false,
            'foo',
        ];
    }

    #[DataProvider('providesGetStringOption')]
    public function test_it_returns_string_option(?string $expected, mixed $optionValue, ?string $default = null): void
    {
        $this->inputMock->expects($this->once())
            ->method('getOption')
            ->with('test-option')
            ->willReturn($optionValue)
        ;

        $commandHelper = new RunCommandHelper($this->inputMock);
        $this->assertSame($expected, $commandHelper->getStringOption('test-option', $default));
    }

    public static function providesGetStringOption(): iterable
    {
        yield 'null returns null' => [null, null];

        yield 'empty string returns null' => [null, ''];

        yield 'whitespace-only returns null' => [null, '   '];

        yield 'non-empty string returns trimmed' => ['path/to/file.json', 'path/to/file.json'];

        yield 'string with leading/trailing whitespace returns trimmed' => ['path/to/file.json', '  path/to/file.json  '];

        yield 'empty with default returns default' => ['default.json', '', 'default.json'];

        yield 'null with default returns default' => ['default.json', null, 'default.json'];

        yield 'value with default returns value' => ['custom.json', 'custom.json', 'default.json'];
    }

    /**
     * @param list<non-empty-string> $expected
     */
    #[DataProvider('providesGetStringListOption')]
    public function test_it_returns_string_list_option(mixed $optionValue, array $expected): void
    {
        $this->inputMock
            ->expects($this->once())
            ->method('getOption')
            ->with('test-option')
            ->willReturn($optionValue)
        ;

        $commandHelper = new RunCommandHelper($this->inputMock);
        $this->assertSame($expected, $commandHelper->getStringListOption('test-option'));
    }

    public static function providesGetStringListOption(): iterable
    {
        yield 'empty array' => [[], []];

        yield 'single value' => [['abc'], ['abc']];

        yield 'several values' => [['abc', 'def'], ['abc', 'def']];

        yield 'values are trimmed' => [['  abc ', 'def  '], ['abc', 'def']];

        yield 'blank values are dropped' => [['', '   ', 'abc'], ['abc']];

        yield 'zero is kept' => [['0'], ['0']];

        yield 'duplicates are dropped and keys are reindexed' => [['abc', 'abc', 'def'], ['abc', 'def']];
    }
}
