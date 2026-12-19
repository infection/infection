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

namespace Infection\Tests\Console;

use function array_map;
use function array_values;
use Infection\Command\ConfigureCommand;
use Infection\Command\Debug\DumpAstCommand;
use Infection\Command\Debug\ListSymbolsCommand;
use Infection\Command\Debug\MockTeamCityCommand;
use Infection\Command\DescribeCommand;
use Infection\Command\Git\GitBaseReferenceCommand;
use Infection\Command\Git\GitChangedFilesCommand;
use Infection\Command\Git\GitChangedLinesCommand;
use Infection\Command\Git\GitDefaultBaseCommand;
use Infection\Command\Git\GitDiffCommand;
use Infection\Command\Git\GitDiffRootCommand;
use Infection\Command\InitialTest\InitialTestRunCommand;
use Infection\Command\ListSourcesCommand;
use Infection\Command\MakeCustomMutatorCommand;
use Infection\Command\RunCommand;
use Infection\Console\Application;
use Infection\Framework\InfectionVersion;
use Infection\Testing\SingletonContainer;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

#[CoversClass(Application::class)]
#[WithEnvironmentVariable('LINES')]
#[WithEnvironmentVariable('COLUMNS')]
#[WithEnvironmentVariable('SHELL_VERBOSITY')]
final class ApplicationTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string}>
     */
    public static function infectionCommandProvider(): iterable
    {
        yield 'configure' => [ConfigureCommand::class];

        yield 'describe' => [DescribeCommand::class];

        yield 'dump AST' => [DumpAstCommand::class];

        yield 'git base reference' => [GitBaseReferenceCommand::class];

        yield 'git changed files' => [GitChangedFilesCommand::class];

        yield 'git diff' => [GitDiffCommand::class];

        yield 'git changed lines' => [GitChangedLinesCommand::class];

        yield 'git default base' => [GitDefaultBaseCommand::class];

        yield 'git diff root' => [GitDiffRootCommand::class];

        yield 'initial test run' => [InitialTestRunCommand::class];

        yield 'list sources' => [ListSourcesCommand::class];

        yield 'list symbols' => [ListSymbolsCommand::class];

        yield 'make custom mutator' => [MakeCustomMutatorCommand::class];

        yield 'mock TeamCity' => [MockTeamCityCommand::class];

        yield 'run' => [RunCommand::class];
    }

    /**
     * @param class-string $commandClass
     */
    #[DataProvider('infectionCommandProvider')]
    public function test_it_registers_the_infection_commands(string $commandClass): void
    {
        $application = new Application(SingletonContainer::getContainer());

        $registeredCommands = array_map(
            get_class(...),
            array_values($application->all()),
        );

        $this->assertContains($commandClass, $registeredCommands);
    }

    public function test_it_uses_the_infection_version(): void
    {
        $versionMock = $this->createMock(InfectionVersion::class);
        $versionMock
            ->expects($this->once())
            ->method('prettyVersion')
            ->willReturn('1.2.3')
        ;

        $application = new Application(
            SingletonContainer::getContainer(),
            $versionMock,
        );

        $this->assertSame('1.2.3', $application->getVersion());
    }

    /**
     * @param non-empty-list<string> $arguments
     * @param list<string>|null $expectedPaths
     */
    #[DataProvider('provideNonCommandArguments')]
    public function test_it_routes_to_run_command_when_first_argument_is_not_a_known_command(
        array $arguments,
        ?array $expectedPaths = null,
    ): void {
        $command = $this->createRunCommandSpy();

        $this->runApplication($command, $arguments);

        $this->assertSame($expectedPaths ?? $arguments, $command->paths);
    }

    public static function provideNonCommandArguments(): iterable
    {
        yield 'source directory' => [['src/']];

        yield 'test directory' => [['tests/']];

        yield 'nested path' => [['src/Foo/Bar/']];

        yield 'several paths' => [['src/', 'tests/']];

        yield 'class' => [['App\Service\Mailer']];

        yield 'fully qualified class' => [['\App\Service\Mailer']];

        yield 'namespace' => [['App\Service\\']];

        yield 'method' => [['App\Service\Mailer::send']];

        yield 'path with backslashes' => [['tests\Service\new\MailerTest.php']];

        yield 'path with a space and quotes' => [['tests/it\'s "my" dir/']];

        yield 'option before the path' => [['--no-interaction', 'src/'], ['src/']];
    }

    public function test_it_does_not_alter_routing_for_known_commands(): void
    {
        $application = new Application(SingletonContainer::getContainer());
        $application->setAutoExit(false);
        $application->setCatchExceptions(true);

        $output = new BufferedOutput();
        $application->run(new StringInput('run --help'), $output);

        $display = $output->fetch();

        $this->assertStringContainsString('Runs the mutation testing', $display);
    }

    public function test_it_does_not_add_the_run_command_when_it_is_given(): void
    {
        $command = $this->createRunCommandSpy();

        $this->runApplication($command, ['run', 'src/']);

        $this->assertSame(['src/'], $command->paths);
    }

    public function test_it_configures_the_input_when_routing_to_the_run_command(): void
    {
        $command = $this->createRunCommandSpy();

        $this->runApplication($command, ['src/', '--no-interaction']);

        $this->assertFalse($command->wasInteractive);
    }

    /**
     * @param list<string> $arguments
     */
    private function runApplication(Command $command, array $arguments): void
    {
        $application = new Application(SingletonContainer::getContainer());
        $application->setAutoExit(false);
        $application->addCommands([$command]);

        $argv = $_SERVER['argv'];
        $_SERVER['argv'] = ['bin/infection', ...$arguments];

        try {
            $application->run(output: new BufferedOutput());
        } finally {
            $_SERVER['argv'] = $argv;
        }
    }

    /**
     * Replaces the real `run` command with a spy, so that routing can be asserted
     * without actually executing a mutation run. It records the paths and the
     * interactivity of the input it ends up receiving.
     *
     * @return Command&object{paths: list<string>|null, wasInteractive: bool|null}
     */
    private function createRunCommandSpy(): Command
    {
        return new #[AsCommand(name: 'run')] class extends Command {
            /** @var list<string>|null */
            public ?array $paths = null;

            public ?bool $wasInteractive = null;

            #[Override]
            protected function configure(): void
            {
                $this
                    ->addArgument('paths', InputArgument::IS_ARRAY | InputArgument::OPTIONAL)
                ;
            }

            #[Override]
            protected function execute(InputInterface $input, OutputInterface $output): int
            {
                $this->paths = $input->getArgument('paths');
                $this->wasInteractive = $input->isInteractive();

                return Command::SUCCESS;
            }
        };
    }
}
