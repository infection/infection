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

namespace Infection\Tests\Process;

use Infection\Process\DryRunProcess;
use Stringable;
use Symfony\Component\Process\Process;

/**
 * Prepares a process in the lifecycle state a test needs.
 *
 * DryRunProcess covers the states our tests currently need and keeps setup
 * simpler than configuring a PHPUnit mock.
 *
 * Tests that need finer control over the lifecycle, such as when the run
 * callback fires or where the process fails, may need a different approach.
 *
 * - Use a real process.
 * - Introduce a dedicated test double, following the simpler example of
 *   MockSplFileInfo.
 * - Use a PHPUnit mock.
 */
final class DryRunProcessBuilder
{
    /**
     * @param list<string> $command
     * @param array<string, string|Stringable|false> $env
     * @param Process::STATUS_READY|Process::STATUS_TERMINATED $status
     */
    private function __construct(
        private array $command,
        private ?string $cwd,
        private array $env,
        private mixed $input,
        private ?float $timeout,
        private ?float $idleTimeout,
        private string $status,
    ) {
    }

    public static function withMinimalTestData(): self
    {
        return new self(
            command: ['phpunit'],
            cwd: null,
            env: [],
            input: null,
            timeout: 60.0,
            idleTimeout: null,
            status: Process::STATUS_READY,
        );
    }

    public static function withCompleteTestData(): self
    {
        return new self(
            command: ['vendor/bin/phpunit', '--configuration', 'phpunit.xml', '--filter', 'FooTest'],
            cwd: __DIR__,
            env: ['APP_ENV' => 'test'],
            input: 'input',
            timeout: 5.0,
            idleTimeout: 2.0,
            status: Process::STATUS_TERMINATED,
        );
    }

    /**
     * @param list<string> $command
     */
    public function withCommand(array $command): self
    {
        $clone = clone $this;
        $clone->command = $command;

        return $clone;
    }

    public function withCwd(?string $cwd): self
    {
        $clone = clone $this;
        $clone->cwd = $cwd;

        return $clone;
    }

    /**
     * @param array<string, string|Stringable|false> $env
     */
    public function withEnv(array $env): self
    {
        $clone = clone $this;
        $clone->env = $env;

        return $clone;
    }

    public function withInput(mixed $input): self
    {
        $clone = clone $this;
        $clone->input = $input;

        return $clone;
    }

    public function withTimeout(?float $timeout): self
    {
        $clone = clone $this;
        $clone->timeout = $timeout;

        return $clone;
    }

    public function withIdleTimeout(?float $idleTimeout): self
    {
        $clone = clone $this;
        $clone->idleTimeout = $idleTimeout;

        return $clone;
    }

    /**
     * @param Process::STATUS_READY|Process::STATUS_TERMINATED $status
     */
    public function withStatus(string $status): self
    {
        $clone = clone $this;
        $clone->status = $status;

        return $clone;
    }

    public function build(): DryRunProcess
    {
        $process = new DryRunProcess(
            $this->command,
            $this->cwd,
            $this->env,
            $this->input,
            $this->timeout,
        );
        $process->setIdleTimeout($this->idleTimeout);

        if ($this->status === Process::STATUS_TERMINATED) {
            $process->start();
        }

        return $process;
    }
}
