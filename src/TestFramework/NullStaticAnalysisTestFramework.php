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

namespace Infection\TestFramework;

use Closure;
use Infection\Mutant\Mutant;
use Infection\Process\MutantProcessContainer;
use Infection\TestFramework\Contracts\InitialRunResults;
use Infection\TestFramework\Contracts\StaticAnalysisTestFramework;
use LogicException;
use Override;

/**
 * Takes the place of the static-analysis framework when no analyser is configured.
 *
 * @deprecated To be removed: this is only to be able to allow to use StaticAnalysisTestFramework without guarding against `null`.
 * @internal
 */
final readonly class NullStaticAnalysisTestFramework implements StaticAnalysisTestFramework
{
    #[Override]
    public function getName(): string
    {
        return 'None';
    }

    #[Override]
    public function getVersion(): string
    {
        return '';
    }

    #[Override]
    public function checkRequirements(): void
    {
    }

    #[Override]
    public function executeInitialRun(?Closure $onProgress = null, ?Closure $onStart = null): InitialRunResults
    {
        return new InitialRunResults('', null);
    }

    #[Override]
    public function test(Mutant $mutant): MutantProcessContainer
    {
        // Disabled static analysis must not be registered as a mutant-process factory.
        throw new LogicException('Cannot create a mutant process when static analysis is disabled.');
    }

    #[Override]
    public function hasJUnitReport(): bool
    {
        return false;
    }
}
