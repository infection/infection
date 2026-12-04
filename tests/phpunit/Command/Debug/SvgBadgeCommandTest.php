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

namespace Infection\Tests\Command\Debug;

use Infection\Command\Debug\SvgBadgeCommand;
use Infection\Console\Application;
use Infection\Testing\SingletonContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(SvgBadgeCommand::class)]
final class SvgBadgeCommandTest extends TestCase
{
    private CommandTester $tester;

    protected function setUp(): void
    {
        $application = new Application(SingletonContainer::getContainer());
        $this->tester = new CommandTester($application->get('debug:svg-badge'));
    }

    public function test_it_documents_how_to_save_the_badge(): void
    {
        $command = new SvgBadgeCommand();

        $this->assertStringContainsString('> badge.svg', $command->getHelp());
    }

    public function test_it_requires_a_score(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Not enough arguments (missing: "score").');

        $this->tester->execute(['--high-threshold' => '40']);
    }

    /** @param array<string, string> $arguments */
    #[DataProvider('scoreProvider')]
    public function test_it_writes_the_badge_to_stdout(
        array $arguments,
        string $expectedTitle,
        string $expectedColor,
    ): void {
        $this->tester->execute($arguments, ['capture_stderr_separately' => true]);

        $this->tester->assertCommandIsSuccessful();
        $this->assertSame('', $this->tester->getErrorOutput());

        $display = $this->tester->getDisplay();
        $svg = new SimpleXMLElement($display);

        $this->assertSame('svg', $svg->getName());
        $this->assertSame($expectedTitle, (string) $svg->title);
        $this->assertStringContainsString('fill="' . $expectedColor . '"', $display);
    }

    public static function scoreProvider(): iterable
    {
        yield 'default thresholds' => [['score' => '75'], 'mutation score: 75%', '#dfb317'];

        yield 'covered MSI with its default label' => [
            ['score' => '75', '--metric' => 'covered-msi'],
            'covered code mutation score: 75%',
            '#dfb317',
        ];

        yield 'custom label with a metric override' => [
            ['score' => '75', '--metric' => 'covered-msi', '--label' => ' API & UI '],
            'API & UI: 75%',
            '#dfb317',
        ];

        yield 'zero' => [['score' => '0'], 'mutation score: 0%', '#e05d44'];

        yield 'fractional score' => [['score' => '89.9'], 'mutation score: 89%', '#dfb317'];

        yield 'maximum score' => [['score' => '100'], 'mutation score: 100%', '#4c1'];

        yield 'custom medium threshold' => [
            ['score' => '75', '--medium-threshold' => '80'],
            'mutation score: 75%',
            '#e05d44',
        ];

        yield 'custom high threshold' => [
            ['score' => '75.5', '--high-threshold' => '75.5'],
            'mutation score: 75%',
            '#4c1',
        ];

        yield 'high threshold below the default medium threshold' => [
            ['score' => '40', '--high-threshold' => '40'],
            'mutation score: 40%',
            '#4c1',
        ];

        yield 'medium threshold above the default high threshold' => [
            ['score' => '95', '--medium-threshold' => '95'],
            'mutation score: 95%',
            '#4c1',
        ];

        yield 'both thresholds overridden' => [
            [
                'score' => '30',
                '--medium-threshold' => '20',
                '--high-threshold' => '40',
            ],
            'mutation score: 30%',
            '#dfb317',
        ];
    }

    /** @param array<string, string> $arguments */
    #[DataProvider('invalidArgumentsProvider')]
    public function test_it_reports_invalid_arguments_on_stderr(array $arguments, string $expectedError): void
    {
        $exitCode = $this->tester->execute(
            $arguments,
            ['capture_stderr_separately' => true],
        );

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame('', $this->tester->getDisplay());
        $this->assertStringContainsString(
            $expectedError,
            $this->tester->getErrorOutput(),
        );
    }

    public static function invalidArgumentsProvider(): iterable
    {
        $scoreError = 'The score must be a number between 0 and 100.';
        $thresholdError = 'The threshold options must be numbers between 0 and 100.';

        yield 'non-numeric score' => [['score' => 'abc'], $scoreError];

        yield 'score below zero' => [['score' => '-0.1'], $scoreError];

        yield 'score above 100' => [['score' => '100.1'], $scoreError];

        yield 'unknown metric' => [
            ['score' => '75', '--metric' => 'coverage'],
            'The metric must be "msi" or "covered-msi".',
        ];

        yield 'non-numeric medium threshold' => [['score' => '75', '--medium-threshold' => 'abc'], $thresholdError];

        yield 'high threshold above 100' => [['score' => '75', '--high-threshold' => '100.1'], $thresholdError];

        yield 'medium threshold above high' => [
            [
                'score' => '75',
                '--medium-threshold' => '50',
                '--high-threshold' => '40',
            ],
            'The medium threshold must be less than or equal to the high threshold.',
        ];
    }
}
