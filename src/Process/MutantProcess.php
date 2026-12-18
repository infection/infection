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

namespace Infection\Process;

use Infection\Mutant\DetectionStatus;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use function sprintf;
use Symfony\Component\Process\Exception\ProcessStartFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;
use function trim;
use Webmozart\Assert\Assert;

/**
 * @internal
 * @final
 */
class MutantProcess
{
    private ?DetectionStatus $result = null;

    private bool $timedOut = false;

    private float $finishedAt = 0.0;

    private string $commandLine;

    private string $resultOutput;

    private float $wallTimeInSeconds;

    public function __construct(
        private Process $process,
        private readonly string $testFrameworkName,
        private MutantProcessDetectionStatusResolver $detectionStatusResolver,
        private readonly bool $includeErrorOutput,
    ) {
    }

    /**
     * @param array<string, string|int> $env
     *
     * @throws ProcessStartFailedException
     * @throws RuntimeException
     */
    public function start(array $env): void
    {
        $this->assertNotFinished();
        $this->process->start(null, $env);
    }

    public function isRunning(): bool
    {
        return $this->result === null && $this->process->isRunning();
    }

    /**
     * @throws ProcessTimedOutException
     */
    public function checkTimeout(): void
    {
        $this->assertNotFinished();
        $this->process->checkTimeout();
    }

    public function getCommandLine(): string
    {
        return $this->commandLine ?? $this->process->getCommandLine();
    }

    public function getTestFrameworkName(): string
    {
        return $this->testFrameworkName;
    }

    public function markAsTimedOut(): void
    {
        $this->assertNotFinished();
        $this->timedOut = true;
    }

    public function isTimedOut(): bool
    {
        return $this->timedOut;
    }

    public function markAsFinished(float $finishedAt): void
    {
        $this->assertNotFinished();

        $stdout = $this->process->getOutput();
        $this->commandLine = $this->process->getCommandLine();
        $this->resultOutput = $this->includeErrorOutput
            ? trim(sprintf("%s\n\n%s", $stdout, $this->process->getErrorOutput()))
            : $stdout;
        $this->wallTimeInSeconds = $this->process instanceof DryRunProcess
            ? 0.0
            : $finishedAt - $this->process->getStartTime();
        $this->result = $this->detectionStatusResolver->resolve(
            $stdout,
            $this->process->getExitCode(),
            $this->timedOut,
        );
        $this->finishedAt = $finishedAt;

        // Evaluation history outlives the process buffers and the resolver's reference to the mutant.
        unset($this->process, $this->detectionStatusResolver);
    }

    public function getFinishedAt(): float
    {
        return $this->finishedAt;
    }

    public function getWallTimeInSeconds(): float
    {
        Assert::notNull($this->result, 'Cannot report wall time before the mutant process has finished.');

        return $this->wallTimeInSeconds;
    }

    public function getResult(): DetectionStatus
    {
        Assert::notNull($this->result, 'Cannot resolve the detection status before the mutant process has finished.');

        return $this->result;
    }

    public function getResultOutput(): string
    {
        Assert::notNull($this->result, 'Cannot report output before the mutant process has finished.');

        return $this->resultOutput;
    }

    private function assertNotFinished(): void
    {
        Assert::null($this->result, 'The mutant process has already finished.');
    }
}
