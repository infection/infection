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

namespace Infection\Tests\TestFramework\PhpUnit\CommandLine;

use Infection\TestFramework\Common\CommandLineBuilder;
use Infection\TestFramework\PhpUnit\CommandLine\ArgumentsAndOptionsBuilder;
use Infection\TestFramework\PhpUnit\CommandLine\MutantCommandLineBuilder;
use Infection\TestFramework\PhpUnit\Config\Builder\MutationConfigBuilder;
use Infection\TestFramework\PhpUnit\Config\Path\PathReplacer;
use Infection\TestFramework\PhpUnit\Config\XmlConfigurationManipulator;
use Infection\TestFramework\PhpUnit\MemoryLimiter;
use Infection\TestFramework\PhpUnit\MemoryLimiterEnvironment;
use Infection\TestFramework\Tracing\TestRunOrderResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\PhpExecutableFinder;

#[CoversClass(MutantCommandLineBuilder::class)]
final class MutantCommandLineBuilderTest extends TestCase
{
    public function test_it_builds_a_mutant_command_with_the_configured_options(): void
    {
        $fileSystem = $this->createStub(Filesystem::class);
        $phpExecutableFinder = $this->createStub(PhpExecutableFinder::class);
        $phpExecutableFinder->method('find')->willReturn('/usr/bin/php');

        $builder = new MutantCommandLineBuilder(
            '/path/to/phpunit',
            new CommandLineBuilder($phpExecutableFinder),
            new MutationConfigBuilder(
                '/tmp',
                '<phpunit/>',
                new XmlConfigurationManipulator(new PathReplacer($fileSystem, '/project'), '/project'),
                '/project',
                new TestRunOrderResolver(),
                $fileSystem,
            ),
            new ArgumentsAndOptionsBuilder(false, [], null, false),
            new MemoryLimiter($this->createStub(MemoryLimiterEnvironment::class)),
        );

        $command = $builder->build([], '/tmp/mutant.php', 'mutation-hash', '/project/Foo.php', '12.5.0', '--verbose');

        $this->assertSame(
            [
                '/usr/bin/php',
                '/path/to/phpunit',
                '--configuration',
                '/tmp/phpunitConfiguration.mutation-hash.infection.xml',
                '--verbose',
            ],
            $command,
        );
    }
}
