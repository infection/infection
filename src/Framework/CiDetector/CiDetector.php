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

namespace Infection\Framework\CiDetector;

use Later\Interfaces\Deferred;
use function Later\lazy;
use function Later\now;
use OndraM\CiDetector\Ci\CiInterface;
use OndraM\CiDetector\CiDetector as BaseCiDetector;
use OndraM\CiDetector\CiDetectorInterface;
use OndraM\CiDetector\Exception\CiNotDetectedException;

/**
 * Only classes in this namespace can depend on ondram/ci-detector (a PHPat rule).
 *
 * @internal
 * @final
 */
readonly class CiDetector
{
    /**
     * @var Deferred<CiInterface|null>
     */
    private Deferred $ci;

    public function __construct(?CiDetectorInterface $detector = new BaseCiDetector())
    {
        if ($detector === null) {
            $this->ci = now(null);

            return;
        }

        $this->ci = lazy(self::wrapDetector($detector));
    }

    public static function disabled(): self
    {
        return new self(null);
    }

    public function isCiDetected(): bool
    {
        return $this->findCi() !== null;
    }

    public function isGitHubActions(): bool
    {
        return $this->findCi()?->getCiName() === BaseCiDetector::CI_GITHUB_ACTIONS;
    }

    public function findCi(): ?CiInterface
    {
        return $this->ci->get();
    }

    /**
     * @return iterable<CiInterface|null>
     */
    private static function wrapDetector(CiDetectorInterface $detector): iterable
    {
        try {
            yield $detector->detect();
        } catch (CiNotDetectedException) {
            yield null;
        }
    }
}
