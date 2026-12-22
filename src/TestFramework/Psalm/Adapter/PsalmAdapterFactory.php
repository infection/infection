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

namespace Infection\TestFramework\Psalm\Adapter;

use Infection\CannotBeInstantiated;
use Infection\StaticAnalysis\StaticAnalysisToolAdapter;
use Infection\StaticAnalysis\StaticAnalysisToolAdapterFactory;
use Infection\TestFramework\Common\CommandLineBuilder;
use Infection\TestFramework\Common\Process\ProcessFactory;
use Infection\TestFramework\Common\VersionParser;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use Infection\TestFramework\Psalm\Mutant\PsalmMutantDetectionStatusResolver;
use Override;
use function Safe\preg_match;
use function sprintf;
use Symfony\Component\Process\PhpExecutableFinder;
use Webmozart\Assert\Assert;

/**
 * @internal
 */
final class PsalmAdapterFactory implements StaticAnalysisToolAdapterFactory
{
    use CannotBeInstantiated;

    /**
     * Psalm rejects most options that are given twice, or ignores both of them.
     */
    private const string RESERVED_OPTION_REGEX = '/^--(?:config|no-progress|output-format|record-references|overlay[^=\s]*)(?=[=\s]|$)/';

    /**
     * @param list<string> $staticAnalysisToolOptions
     */
    #[Override]
    public static function create(
        ProcessFactory $processFactory,
        string $staticAnalysisConfigPath,
        string $staticAnalysisToolExecutable,
        float $timeout,
        string $tmpDir,
        array $staticAnalysisToolOptions,
        ShellCommandRunner $shellCommandRunner,
    ): StaticAnalysisToolAdapter {
        self::assertNoReservedOption($staticAnalysisToolOptions);

        return new PsalmAdapter(
            $processFactory,
            new PsalmMutantDetectionStatusResolver(),
            $staticAnalysisConfigPath,
            $staticAnalysisToolExecutable,
            new CommandLineBuilder(
                new PhpExecutableFinder(),
            ),
            new VersionParser(),
            $timeout,
            $staticAnalysisToolOptions,
            $shellCommandRunner,
        );
    }

    /**
     * @param list<string> $options
     */
    private static function assertNoReservedOption(array $options): void
    {
        foreach ($options as $option) {
            $matches = [];

            Assert::same(
                preg_match(self::RESERVED_OPTION_REGEX, $option, $matches),
                0,
                sprintf(
                    'The static analysis tool option "%s" cannot be used with Psalm: Infection sets it.',
                    $matches[0] ?? '',
                ),
            );
        }
    }
}
