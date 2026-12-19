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

namespace Infection\TestFramework\PhpUnit\Version;

use Infection\TestFramework\Common\Version\BaseVersion;

/**
 * @internal
 */
final class Version extends BaseVersion
{
    public function usesHashForDataSets(): bool
    {
        return $this->isAtLeast('10');
    }

    public function prefixesNamedDataSets(): bool
    {
        // PHPUnit 12.4.1 restored the previous filter format.
        // https://github.com/sebastianbergmann/phpunit/pull/6364
        return $this->isAtLeast('12.3.0')
            && !$this->isAtLeast('12.4.1');
    }

    public function supportsExecutionOrder(): bool
    {
        return $this->isAtLeast('7.2');
    }

    public function supportsDefectsOrder(): bool
    {
        return $this->isAtLeast('7.3');
    }

    public function supportsCacheDirectory(): bool
    {
        return $this->isAtLeast('10.0');
    }

    public function usesTestRunHistory(): bool
    {
        return $this->isAtLeast('13.3');
    }

    public function requiresSeparateStopOnError(): bool
    {
        return $this->isAtLeast('10.0');
    }

    public function requiresBothDeprecationFlagsToStop(): bool
    {
        // These releases split failOnDeprecation from failOnPhpunitDeprecation
        // while stopOnDeprecation still covered both kinds of deprecation.
        return
            $this->isAtLeast('10.5.32') && !$this->isAtLeast('11.0')
            || $this->isAtLeast('11.3.3') && !$this->isAtLeast('11.5');
    }

    public function supportsFailOnAttributes(): bool
    {
        return $this->isAtLeast('5.2');
    }

    public function supportsConfigurationValidation(): bool
    {
        // https://github.com/sebastianbergmann/phpunit/commit/e85b58eda9e750763f3b26fb416612d5931299aa
        return $this->isAtLeast('13.2.0');
    }

    public function supportsJsonOutput(): bool
    {
        // https://github.com/sebastianbergmann/phpunit/pull/7198
        return $this->isAtLeast('13.5.0');
    }

    public function reportsSchemaErrorsAsWarnings(): bool
    {
        return $this->isAtLeast('10.0');
    }

    public function requiresOriginalCoverageSources(): bool
    {
        return $this->isAtLeast('12.0');
    }

    public function supportsSourceElement(): bool
    {
        return $this->isAtLeast('10.1');
    }

    public function requiresCoverageElement(): bool
    {
        return $this->isAtLeast('10');
    }

    public function supportsCoverageElement(): bool
    {
        return $this->isAtLeast('9.3');
    }

    public function supportsExcludingSourceFromCoverage(): bool
    {
        return $this->isAtLeast('12.5');
    }

    public function supportsExecutionOrderDefectsRandom(): bool
    {
        // The initial run disables the history needed to order by defects.
        // PHPUnit 13 ignored this combination until 13.3 started warning about it.
        // https://github.com/sebastianbergmann/phpunit/blob/13.3.0/src/TextUI/Application.php
        if ($this->isAtLeast('13.0')) {
            return false;
        }

        return
            $this->isAtLeast('10.5.48') && !$this->isAtLeast('11.0')
            || $this->isAtLeast('11.5.27') && !$this->isAtLeast('12.0')
            || $this->isAtLeast('12.2.7');
    }
}
