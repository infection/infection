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

namespace Infection\TestFramework\Psalm\Throwable;

use RuntimeException;
use function sprintf;

/**
 * Psalm cannot answer for any mutant. The run has to stop: it would report every one of them
 * as escaped although nothing has analysed them.
 *
 * @internal
 */
final class OverlayAnalysisUnavailable extends RuntimeException
{
    private const string CHANGED_PROJECT_HINT = 'Something changed after Infection recorded the references with Psalm. Nothing may write to the directories that Psalm analyses, or to its cache, while Infection runs. A likely cause is a "tmpDir" of Infection inside one of these directories: move it, or add it to <ignoreFiles> in the Psalm configuration. The tests may write files there too.';

    private const string SETUP_HINT = 'Check the Psalm configuration and the static analysis tool options: Psalm refuses some of its options together with "--overlay".';

    public static function fromFailure(string $kind, string $reason): self
    {
        return new self(sprintf(
            "Psalm cannot analyse the mutants (%s): %s\n%s",
            $kind,
            $reason,
            match ($kind) {
                'config', 'invalid_request' => self::SETUP_HINT,
                default => self::CHANGED_PROJECT_HINT,
            },
        ));
    }

    public static function fromUnsupportedProtocol(int $version, int $supportedVersion): self
    {
        return new self(sprintf(
            'Psalm answers with version %d of its overlay protocol, but this version of Infection only supports version %d. Use another version of Psalm or of Infection.',
            $version,
            $supportedVersion,
        ));
    }
}
