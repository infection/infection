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

namespace Infection\Tests\Container;

use Error;
use Infection\Configuration\Configuration;
use Infection\Configuration\SourceFilter\PlainFilter;
use Infection\Container\Container;
use Infection\Event\EventDispatcher\EventCollectingEventDispatcher;
use Infection\Event\EventDispatcher\EventDispatcher;
use Infection\Event\EventDispatcher\SyncEventDispatcher;
use Infection\Event\Events\ArtefactCollection\InitialTestExecution\InitialTestCaseWasCompleted;
use Infection\Event\Events\ArtefactCollection\InitialTestExecution\InitialTestSuiteWasFinished;
use Infection\Event\Events\ArtefactCollection\InitialTestExecution\InitialTestSuiteWasStarted;
use Infection\Logger\ArtefactCollection\InitialTestsExecution\InitialTestsExecutionLogger;
use Infection\Logger\MutationGeneration\MutationGenerationLogger;
use Infection\TestFramework\Coverage\Locator\Throwable\ReportLocationThrowable;
use Infection\Testing\SingletonContainer;
use Infection\Tests\Configuration\ConfigurationBuilder;
use Infection\Tests\Configuration\Entry\LogsBuilder;
use Infection\Tests\Reflection\ContainerReflection;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use Psr\Log\Test\TestLogger;
use function sprintf;
use Symfony\Component\Console\Output\NullOutput;
use Webmozart\Assert\InvalidArgumentException as AssertException;

#[CoversClass(Container::class)]
#[Group('integration')]
final class ContainerTest extends TestCase
{
    private static ?Container $container = null;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        self::$container = Container::create();
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        self::$container = null;
    }

    public function test_it_can_be_instantiated_without_any_services(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown service "Infection\Configuration\SourceFilter\PlainFilter"');

        $container = new Container([]);

        $container->get(PlainFilter::class);
    }

    public function test_it_can_build_simple_services_without_configuration(): void
    {
        $this->expectNotToPerformAssertions();

        $container = new Container([]);

        $container->getFileSystem();
    }

    public function test_it_can_resolve_some_dependencies_without_configuration(): void
    {
        $this->expectNotToPerformAssertions();

        $container = new Container([]);

        $container->getAdapterInstallationDecider();
    }

    public function test_it_can_resolve_all_dependencies_with_configuration(): void
    {
        $this->expectNotToPerformAssertions();

        $container = SingletonContainer::getContainer();

        $container->getSubscriberRegisterer();
        $container->getTestFrameworkFinder();
    }

    public function test_it_can_be_instantiated_with_the_project_services(): void
    {
        $this->expectNotToPerformAssertions();

        $container = SingletonContainer::getContainer();

        $container->getFileSystem();
    }

    public function test_it_can_build_lazy_source_file_data_factory_that_fails_on_use(): void
    {
        $newContainer = SingletonContainer::getContainer()->withValues(
            new NullLogger(),
            new NullOutput(),
            existingCoveragePath: '/path/to/coverage',
        );

        $traces = $newContainer->getTraceProvider()->provideTraces();

        $this->expectException(ReportLocationThrowable::class);

        foreach ($traces as $trace) {
            $this->fail();
        }
    }

    #[WithEnvironmentVariable('GITHUB_ACTIONS', 'true')]
    public function test_it_keeps_automatic_github_annotations_when_progress_is_forced(): void
    {
        $configuration = Container::create()
            ->withValues(new NullLogger(), new NullOutput(), forceProgress: true)
            ->getConfiguration()
        ;

        $this->assertFalse($configuration->noProgress);
        $this->assertTrue($configuration->logs->getUseGitHubAnnotationsLogger());
    }

    public function test_it_provides_a_friendly_error_when_attempting_to_configure_it_with_both_no_progress_and_force_progress(): void
    {
        $container = SingletonContainer::getContainer();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot force progress and set no progress at the same time');

        $container->withValues(
            new NullLogger(),
            new NullOutput(),
            noProgress: true,
            forceProgress: true,
        );
    }

    public function test_it_uses_the_standard_dispatcher_when_event_collection_is_disabled(): void
    {
        $container = Container::create()->cloneWithService(
            Configuration::class,
            ConfigurationBuilder::withMinimalTestData()->build(),
        );

        $this->assertInstanceOf(
            SyncEventDispatcher::class,
            $container->getEventDispatcher(),
        );
    }

    public function test_it_uses_the_collecting_dispatcher_when_event_collection_is_enabled(): void
    {
        $configuration = ConfigurationBuilder::withMinimalTestData()
            ->withLogs(
                LogsBuilder::withMinimalTestData()
                    ->withDebugEventsLogFilePath('/events.jsonl')
                    ->build(),
            )
            ->build()
        ;

        $container = Container::create()->cloneWithService(
            Configuration::class,
            $configuration,
        );

        $this->assertInstanceOf(
            EventCollectingEventDispatcher::class,
            $container->getEventDispatcher(),
        );
    }

    #[DataProvider('provideStaticAnalysisModes')]
    public function test_it_logs_initial_runs_with_the_same_logger(?string $staticAnalysisTool): void
    {
        $testsLogger = $this->createMock(InitialTestsExecutionLogger::class);
        $testsLogger->expects($this->exactly(2))->method('start');
        $testsLogger->expects($this->exactly(2))->method('advance');
        $testsLogger->expects($this->exactly(2))->method('finish');

        $dispatcher = new SyncEventDispatcher();
        $container = Container::create()
            ->withValues(
                new NullLogger(),
                new NullOutput(),
                staticAnalysisTool: $staticAnalysisTool,
            )
            ->cloneWithService(EventDispatcher::class, $dispatcher)
            ->cloneWithService(InitialTestsExecutionLogger::class, $testsLogger)
        ;

        $container->getSubscriberRegisterer()->registerSubscribers();

        $dispatcher->dispatch(new InitialTestSuiteWasStarted('PHPUnit', '6.5.4'));
        $dispatcher->dispatch(new InitialTestSuiteWasStarted('PHPStan', '2.1.0'));
        $dispatcher->dispatch(new InitialTestCaseWasCompleted('PHPUnit'));
        $dispatcher->dispatch(new InitialTestCaseWasCompleted('PHPStan'));
        $dispatcher->dispatch(new InitialTestSuiteWasFinished('PHPUnit', 'phpunit run', 'Tests passed'));
        $dispatcher->dispatch(new InitialTestSuiteWasFinished('PHPStan', 'phpstan analyse', 'No errors'));
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function provideStaticAnalysisModes(): iterable
    {
        yield 'static analysis disabled' => [null];

        yield 'static analysis enabled' => ['debug'];
    }

    #[DataProvider('provideMutationGenerationProgressModes')]
    public function test_it_shares_mutation_generation_diagnostics_without_changing_the_default_logger(bool $noProgress): void
    {
        $logger = new TestLogger();
        $configuration = ConfigurationBuilder::withMinimalTestData()
            ->withNoProgress($noProgress)
            ->build()
        ;
        $container = Container::create()
            ->cloneWithService(
                Configuration::class,
                $configuration,
            )
            ->cloneWithService(
                LoggerInterface::class,
                $logger,
            )
        ;

        $this->assertSame(
            $logger,
            $container->getLogger(),
        );

        // Resolving this service failed when diagnostics were a second PSR logger candidate.
        $container->getConsoleOutput();
        $container->getNodeTraverserFactory();

        $progressLogger = $container->get(MutationGenerationLogger::class);
        $progressLogger->start(1);

        $container->getMutationGenerationDiagnosticLogger()->warning('Unknown mutator.');

        $expected = [
            [
                'level' => LogLevel::WARNING,
                'message' => 'Unknown mutator.',
                'context' => [],
            ],
        ];

        $this->assertSame(
            $noProgress ? $expected : [],
            $logger->records,
        );

        $progressLogger->advance();
        $progressLogger->finish();

        $this->assertSame(
            $expected,
            $logger->records,
        );
    }

    public static function provideMutationGenerationProgressModes(): iterable
    {
        yield 'progress enabled' => [false];

        yield 'progress disabled' => [true];
    }

    public static function provideServicesWithReflection(): iterable
    {
        foreach (SingletonContainer::getContainer() as $id) {
            /** @var class-string $id */
            yield $id => [$id];
        }
    }

    /**
     * @param class-string $id
     */
    #[DataProvider('provideServicesWithReflection')]
    public function test_factory_is_essential(string $id): void
    {
        $container = Container::create();

        $container->remove($id);

        try {
            $service = self::createService($container, $id);
        } catch (InvalidArgumentException $e) {
            // All good: the service needs a factory
            $this->assertStringContainsString('Unknown service ', $e->getMessage());

            return;
        }

        // Another happy path: the service cannot be created without a factory
        if ($service === null) {
            $this->expectNotToPerformAssertions();

            return;
        }

        $this->assertInstanceOf(
            $id,
            $service,
            sprintf('Service should be an instance of "%s"', $id),
        );

        // Here we can check that all other services can be created without a factory for this service
        // Iterate over $reflection->iterateExpectedConcreteServices(), calling getService() for each service
    }

    /**
     * @param class-string $id
     */
    #[DataProvider('provideServicesWithReflection')]
    public function test_it_can_provide_all_services_bound_to_an_implementation(string $id): void
    {
        $this->assertNotNull(self::$container);

        $service = self::createService(self::$container, $id);

        // The service cannot be created without extra configuration
        if ($service === null) {
            return;
        }

        $this->assertInstanceOf(
            $id,
            $service,
            sprintf('Service "%s" should be an instance of "%s"', $service::class, $id),
        );
    }

    public static function provideExpectedConcreteServicesWithReflection(): iterable
    {
        $reflection = new ContainerReflection(SingletonContainer::getContainer());

        foreach ($reflection->iterateExpectedConcreteServices() as $methodName => $id) {
            yield $methodName => [$id, $methodName];
        }
    }

    /**
     * @param class-string $id
     */
    #[DataProvider('provideExpectedConcreteServicesWithReflection')]
    public function test_it_can_provide_all_services(string $id, string $methodName): void
    {
        $this->assertNotNull(self::$container);

        try {
            $service = self::$container->{$methodName}();
        } catch (Error|AssertException) {
            // Ignore services that require extra configuration
            return;
        }

        $this->assertInstanceOf(
            $id,
            $service,
            sprintf('Service should be an instance of "%s"', $id),
        );

        $this->assertSame($service, self::$container->get($id));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     * @return ?T
     */
    private static function createService(Container $container, string $id): ?object
    {
        try {
            return $container->get($id);
        } catch (Error|AssertException) {
            // Ignore services that require extra configuration (cause errors or assertions without it)
            return null;
        }
    }
}
