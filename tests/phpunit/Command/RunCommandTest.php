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
use Infection\Console\Application;
use Infection\Container\Container;
use Infection\FileSystem\Locator\RootsFileOrDirectoryLocator;
use Infection\Metrics\MaxEscapedMutantsReached;
use Infection\Metrics\MaxTimeoutCountReached;
use Infection\Metrics\MinMsiCheckFailed;
use Infection\Source\Exception\NoSourceFound;
use Infection\TestFramework\Common\Throwable\InitialTestsFailed;
use Infection\TestFramework\Contracts\Throwable\InitialTestsFailed as InitialTestsFailedContract;
use Infection\Testing\SingletonContainer;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;
use Throwable;

#[CoversClass(RunCommand::class)]
final class RunCommandTest extends TestCase
{
    public function test_it_fails_when_threads_value_is_string_but_not_max(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The value of option `--threads` must be a positive integer, "auto" or "max". String "abc" provided.');

        $app = new Application(SingletonContainer::getContainer());

        $tester = new CommandTester($app->find('run'));

        $result = $tester->execute(['--threads' => 'abc']);
        $this->assertSame(1, $result);
    }

    public function test_it_fails_when_show_mutations_value_is_string_but_not_max(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The value of option `--show-mutations` must be of type integer or string "max". String "abc" provided.');

        $app = new Application(SingletonContainer::getContainer());

        $tester = new CommandTester($app->find('run'));

        $result = $tester->execute(['--show-mutations' => 'abc']);
        $this->assertSame(1, $result);
    }

    public function test_it_fails_when_formatter_value_is_unknown(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The value of option `--formatter` must be one of "dot", "progress", "teamcity". "abc" provided.');

        $app = new Application(SingletonContainer::getContainer());

        $tester = new CommandTester($app->find('run'));

        $tester->execute([
            '--formatter' => 'abc',
            '--configuration' => 'non-existent.json5',
        ]);
    }

    public function test_it_fails_when_both_test_framework_option_names_are_passed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot pass both the legacy option "--test-framework-options" and "--test-framework-extra-args".');

        $app = new Application(SingletonContainer::getContainer());

        $tester = new CommandTester($app->find('run'));

        $tester->execute([
            '--test-framework-options' => '',
            '--test-framework-extra-args' => '',
        ]);
    }

    public function test_it_fails_when_positional_source_path_and_filter_option_are_both_provided(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot pass source paths as positional arguments together with the "--filter" option. Use either form, not both.');

        $app = new Application(SingletonContainer::getContainer());

        $tester = new CommandTester($app->find('run'));

        $tester->execute([
            'paths' => ['src/Engine.php'],
            '--filter' => 'src/Engine.php',
        ]);
    }

    public function test_it_fails_when_positional_test_path_and_test_framework_extra_args_are_both_provided(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot pass test paths as positional arguments together with the "--test-framework-extra-args" option.');

        $app = new Application(SingletonContainer::getContainer());

        $tester = new CommandTester($app->find('run'));

        $tester->execute([
            'paths' => ['tests/phpunit/EngineTest.php'],
            '--test-framework-extra-args' => 'tests/phpunit/EngineTest.php',
        ]);
    }

    public function test_it_fails_when_positional_source_path_and_git_diff_filter_are_both_provided(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot pass positional paths together with "--git-diff-filter" / "--git-diff-lines". Use either form, not both.');

        $app = new Application(SingletonContainer::getContainer());

        $tester = new CommandTester($app->find('run'));

        $tester->execute([
            'paths' => ['src/Engine.php'],
            '--git-diff-filter' => 'AM',
        ]);
    }

    public function test_it_fails_when_a_positional_path_does_not_exist_on_disk(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Invalid positional argument "src/DefinitelyDoesNotExist.php": expected a readable file or directory, a source path filter or a source symbol selector.',
        );

        $app = new Application(SingletonContainer::getContainer());

        $tester = new CommandTester($app->find('run'));

        $tester->execute([
            'paths' => ['src/DefinitelyDoesNotExist.php'],
        ]);
    }

    #[DataProvider('invalidProjectRootDirectoryProvider')]
    public function test_it_fails_when_the_logger_project_root_directory_is_invalid(
        string $directory,
        string $expectedMessage,
    ): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $app = new Application(SingletonContainer::getContainer());

        $tester = new CommandTester($app->find('run'));

        $tester->execute([
            '--configuration' => '/path/to/non-existent/infection.json5',
            '--logger-project-root-directory' => $directory,
        ]);
    }

    public static function invalidProjectRootDirectoryProvider(): iterable
    {
        yield 'relative path with a percent sign (sprintf message corruption)' => [
            'directory' => '80%',
            'expectedMessage' => 'Expected the path "80%" to be an absolute path.',
        ];

        yield 'relative path with a conversion specification (sprintf message corruption)' => [
            'directory' => '80%s',
            'expectedMessage' => 'Expected the path "80%s" to be an absolute path.',
        ];

        yield 'relative path with an escaped percent sign (sprintf message corruption)' => [
            'directory' => '80%%',
            'expectedMessage' => 'Expected the path "80%%" to be an absolute path.',
        ];

        yield 'non-existent directory with a percent sign (sprintf message corruption)' => [
            'directory' => '/path/to/80%',
            'expectedMessage' => 'Expected the path "/path/to/80%" to point to a readable directory.',
        ];

        yield 'non-existent directory with a conversion specification (sprintf message corruption)' => [
            'directory' => '/path/to/80%s',
            'expectedMessage' => 'Expected the path "/path/to/80%s" to point to a readable directory.',
        ];

        yield 'non-existent directory with an escaped percent sign (sprintf message corruption)' => [
            'directory' => '/path/to/80%%',
            'expectedMessage' => 'Expected the path "/path/to/80%%" to point to a readable directory.',
        ];
    }

    public function test_it_rethrows_when_no_source_to_mutate_was_found_without_a_filter(): void
    {
        $expected = NoSourceFound::noExecutableSourceCode();

        $tester = $this->createCommandTesterFailingOnStartUp($expected);

        $this->expectExceptionObject($expected);

        $tester->execute([]);
    }

    public static function caughtFailureProvider(): iterable
    {
        yield 'no source left to mutate after filtering' => [
            'failure' => NoSourceFound::noExecutableSourceCodeForDiff(),
            'expectedStatusCode' => 0,
        ];

        yield 'initial tests failed' => [
            'failure' => new InitialTestsFailed('Project tests must be in a passing state before running Infection.'),
        ];

        yield 'custom framework initial run failed' => [
            'failure' => new class('Custom initial run failed.') extends RuntimeException implements InitialTestsFailedContract {
            },
        ];

        yield 'minimum MSI not reached' => [
            'failure' => MinMsiCheckFailed::createForMsi(80.0, 20.0),
        ];

        yield 'too many timeouts' => [
            'failure' => MaxTimeoutCountReached::create(1, 2),
        ];

        yield 'maximum number of escaped mutants reached' => [
            'failure' => MaxEscapedMutantsReached::create(1),
        ];
    }

    #[DataProvider('caughtFailureProvider')]
    public function test_it_reports_a_caught_failure(Throwable $failure, int $expectedStatusCode = 1): void
    {
        $tester = $this->createCommandTesterFailingOnStartUp($failure);

        $tester->execute([]);

        $this->assertSame($expectedStatusCode, $tester->getStatusCode());
        $this->assertStringContainsString($failure->getMessage(), $tester->getDisplay(normalize: true));
    }

    private function createCommandTesterFailingOnStartUp(Throwable $failure): CommandTester
    {
        // Fail on the first service requested in startUp()
        $container = Container::create()->cloneWithService(
            RootsFileOrDirectoryLocator::class,
            static fn (): never => throw $failure,
        );

        $application = new Application($container);

        return new CommandTester($application->find('run'));
    }
}
