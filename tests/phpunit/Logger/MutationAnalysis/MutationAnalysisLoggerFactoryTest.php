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

namespace Infection\Tests\Logger\MutationAnalysis;

use Infection\Framework\Console\Terminal;
use Infection\Framework\Enum\EnumBucket;
use Infection\Logger\MutationAnalysis\ConsoleDotLogger;
use Infection\Logger\MutationAnalysis\ConsoleProgressBarLogger;
use Infection\Logger\MutationAnalysis\MutationAnalysisLoggerFactory;
use Infection\Logger\MutationAnalysis\MutationAnalysisLoggerName;
use Infection\Logger\MutationAnalysis\TeamCity\TeamCity;
use Infection\Logger\MutationAnalysis\TeamCity\TeamCityLogger;
use Infection\Testing\SingletonContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Terminal as SymfonyTerminal;

#[Group('integration')]
#[CoversClass(MutationAnalysisLoggerFactory::class)]
final class MutationAnalysisLoggerFactoryTest extends TestCase
{
    #[DataProvider('loggerProvider')]
    public function test_it_can_create_all_known_factories(
        MutationAnalysisLoggerName $name,
        string $expectedFormatterClassName,
    ): void {
        $outputStub = $this->createStub(OutputInterface::class);
        $outputStub
            ->method('isDecorated')
            ->willReturn(false)
        ;

        $factory = new MutationAnalysisLoggerFactory(
            $outputStub,
            new TeamCity(
                timeoutsAsEscaped: false,
                differ: SingletonContainer::getContainer()->getDiffer(),
            ),
            '/path/to/project/infection.json5',
            new Terminal(new SymfonyTerminal()),
        );

        $logger = $factory->create($name, 50);

        $this->assertInstanceOf($expectedFormatterClassName, $logger);
    }

    public static function loggerProvider(): iterable
    {
        $bucket = EnumBucket::create(MutationAnalysisLoggerName::class);

        yield [
            $bucket->take(MutationAnalysisLoggerName::DOT),
            ConsoleDotLogger::class,
        ];

        yield [
            $bucket->take(MutationAnalysisLoggerName::PROGRESS),
            ConsoleProgressBarLogger::class,
        ];

        yield [
            $bucket->take(MutationAnalysisLoggerName::TEAMCITY),
            TeamCityLogger::class,
        ];

        $bucket->assertIsEmpty();
    }
}
