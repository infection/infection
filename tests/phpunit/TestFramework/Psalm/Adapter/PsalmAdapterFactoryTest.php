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

namespace Infection\Tests\TestFramework\Psalm\Adapter;

use Infection\StaticAnalysis\StaticAnalysisToolAdapter;
use Infection\TestFramework\Common\Process\DryRunAwareProcessFactory;
use Infection\TestFramework\Contracts\FakeShellCommandRunner;
use Infection\TestFramework\Psalm\Adapter\PsalmAdapterFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PsalmAdapterFactory::class)]
final class PsalmAdapterFactoryTest extends TestCase
{
    public function test_it_can_create_an_adapter(): void
    {
        $adapter = self::createAdapter([]);

        $this->assertSame('Psalm', $adapter->getName());
    }

    #[DataProvider('reservedOptionsProvider')]
    public function test_it_refuses_the_options_that_infection_sets(string $option, string $expectedName): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            "The static analysis tool option \"{$expectedName}\" cannot be used with Psalm: Infection sets it.",
        );

        self::createAdapter(['--memory-limit=4G', $option]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function reservedOptionsProvider(): iterable
    {
        yield 'config' => ['--config=psalm.xml', '--config'];

        yield 'output format' => ['--output-format=json', '--output-format'];

        yield 'option with a space instead of an equals sign' => ['--output-format json', '--output-format'];

        yield 'progress' => ['--no-progress', '--no-progress'];

        yield 'references' => ['--record-references', '--record-references'];

        yield 'overlay' => ['--overlay=src/A.php=/tmp/A.php', '--overlay'];

        yield 'overlay request' => ['--overlays-from=request.json', '--overlays-from'];

        yield 'overlay timeout' => ['--overlay-timeout=60', '--overlay-timeout'];
    }

    public function test_it_accepts_the_other_options(): void
    {
        $adapter = self::createAdapter(['--threads=4', '--no-progress-bar', '--show-info=false']);

        $this->assertSame('Psalm', $adapter->getName());
    }

    /**
     * @param list<string> $options
     */
    private static function createAdapter(array $options): StaticAnalysisToolAdapter
    {
        return PsalmAdapterFactory::create(
            new DryRunAwareProcessFactory(false),
            '/path/to/psalm-config-path',
            '/path/to/psalm',
            32.3,
            '/tmp',
            $options,
            new FakeShellCommandRunner(),
        );
    }
}
