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

namespace Infection\Tests\TestFramework\Logger;

use Infection\Event\EventDispatcher\EventDispatcher;
use Infection\Event\Events\ArtefactCollection\InitialTestExecution\InitialTestCaseWasCompleted;
use Infection\Event\Events\ArtefactCollection\InitialTestExecution\InitialTestSuiteWasFinished;
use Infection\Event\Events\ArtefactCollection\InitialTestExecution\InitialTestSuiteWasStarted;
use Infection\Framework\OperatingSystem;
use Infection\TestFramework\Logger\EventDispatchingTestFrameworkLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EventDispatchingTestFrameworkLogger::class)]
final class EventDispatchingTestFrameworkLoggerTest extends TestCase
{
    public function test_it_dispatches_structured_observations_in_reported_order(): void
    {
        $events = [];

        $dispatcher = $this->createMock(EventDispatcher::class);
        $dispatcher
            ->expects($this->exactly(5))
            ->method('dispatch')
            ->willReturnCallback(static function (object $event) use (&$events): void {
                $events[] = $event;
            })
        ;

        $logger = new EventDispatchingTestFrameworkLogger($dispatcher);
        $logger->initialRunStarted('PHPUnit', '12.5');
        $logger->initialRunProgressed('PHPUnit');
        $logger->initialRunFinished('PHPUnit', ['./phpunit', '--configuration=some config.xml'], 'test output');
        $logger->initialRunStarted('PHPStan', '2.1');
        $logger->initialRunFinished('PHPStan', ['./phpstan', 'analyse'], 'analysis output');

        $phpUnitCommandLine = OperatingSystem::isWindows()
            ? './phpunit "--configuration=some config.xml"'
            : "'./phpunit' '--configuration=some config.xml'";
        $phpStanCommandLine = OperatingSystem::isWindows()
            ? './phpstan analyse'
            : "'./phpstan' 'analyse'";

        $expected = [
            new InitialTestSuiteWasStarted('PHPUnit', '12.5'),
            new InitialTestCaseWasCompleted('PHPUnit'),
            new InitialTestSuiteWasFinished('PHPUnit', $phpUnitCommandLine, 'test output'),
            new InitialTestSuiteWasStarted('PHPStan', '2.1'),
            new InitialTestSuiteWasFinished('PHPStan', $phpStanCommandLine, 'analysis output'),
        ];

        $this->assertEquals($expected, $events);
    }
}
