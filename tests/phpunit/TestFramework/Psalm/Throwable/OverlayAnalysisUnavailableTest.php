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

namespace Infection\Tests\TestFramework\Psalm\Throwable;

use Infection\TestFramework\Psalm\Throwable\OverlayAnalysisUnavailable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(OverlayAnalysisUnavailable::class)]
final class OverlayAnalysisUnavailableTest extends TestCase
{
    #[DataProvider('failuresProvider')]
    public function test_it_tells_what_failed_and_what_to_do(string $kind, string $expected): void
    {
        $exception = OverlayAnalysisUnavailable::fromFailure($kind, 'The reason');

        $this->assertSame($expected, $exception->getMessage());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function failuresProvider(): iterable
    {
        $changedProject = <<<'TXT'
            Something changed after Infection recorded the references with Psalm. Nothing may write to the directories that Psalm analyses, or to its cache, while Infection runs. A likely cause is a "tmpDir" of Infection inside one of these directories: move it, or add it to <ignoreFiles> in the Psalm configuration. The tests may write files there too.
            TXT;

        yield 'references_stale' => [
            'references_stale',
            "Psalm cannot analyse the mutants (references_stale): The reason\n{$changedProject}",
        ];

        yield 'references_not_recorded' => [
            'references_not_recorded',
            "Psalm cannot analyse the mutants (references_not_recorded): The reason\n{$changedProject}",
        ];

        yield 'project_changed' => [
            'project_changed',
            "Psalm cannot analyse the mutants (project_changed): The reason\n{$changedProject}",
        ];

        $setup = 'Check the Psalm configuration and the static analysis tool options: Psalm refuses some of its options together with "--overlay".';

        yield 'config' => [
            'config',
            "Psalm cannot analyse the mutants (config): The reason\n{$setup}",
        ];

        yield 'invalid_request' => [
            'invalid_request',
            "Psalm cannot analyse the mutants (invalid_request): The reason\n{$setup}",
        ];
    }

    public function test_it_tells_which_protocol_version_is_supported(): void
    {
        $exception = OverlayAnalysisUnavailable::fromUnsupportedProtocol(2, 0);

        $this->assertSame(
            'Psalm answers with version 2 of its overlay protocol, but this version of Infection only supports version 0. Use another version of Psalm or of Infection.',
            $exception->getMessage(),
        );
    }
}
