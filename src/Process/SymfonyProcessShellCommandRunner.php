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

use function array_merge;
use Closure;
use Infection\TestFramework\Contracts\CompletedProcess;
use Infection\TestFramework\Contracts\ShellCommandRunner;
use Override;
use Stringable;
use Symfony\Component\Process\Process;
use function trim;
use Webmozart\Assert\Assert;

/**
 * @internal
 */
final readonly class SymfonyProcessShellCommandRunner implements ShellCommandRunner
{
    #[Override]
    public function mustRun(
        array $command,
        ?Closure $callback = null,
        ?string $cwd = null,
        array $env = [],
        mixed $input = null,
        ?float $timeout = self::DEFAULT_TIMEOUT,
        ?float $idleTimeout = null,
        bool $trimOutput = true,
    ): string {
        $process = self::createProcess(
            $command,
            $cwd,
            $env,
            $input,
            $timeout,
            $idleTimeout,
        );

        $stdout = $process->mustRun($callback)->getOutput();

        return $trimOutput ? trim($stdout) : $stdout;
    }

    #[Override]
    public function run(
        array $command,
        ?Closure $callback = null,
        ?string $cwd = null,
        array $env = [],
        mixed $input = null,
        ?float $timeout = self::DEFAULT_TIMEOUT,
        ?float $idleTimeout = null,
        bool $trimOutput = true,
    ): CompletedProcess {
        $process = self::createProcess(
            $command,
            $cwd,
            $env,
            $input,
            $timeout,
            $idleTimeout,
        );

        $process->run($callback);

        $exitCode = $process->getExitCode();
        Assert::integer($exitCode);

        $stdout = $process->getOutput();
        $stderr = $process->getErrorOutput();

        return new CompletedProcess(
            $command,
            $exitCode,
            $trimOutput ? trim($stdout) : $stdout,
            $trimOutput ? trim($stderr) : $stderr,
        );
    }

    /**
     * @param string[] $command
     * @param array<string, string|Stringable|false> $env
     */
    private static function createProcess(
        array $command,
        ?string $cwd,
        array $env,
        mixed $input,
        ?float $timeout,
        ?float $idleTimeout,
    ): Process {
        $process = new Process(
            $command,
            $cwd,
            array_merge(['SHELL_VERBOSITY' => ShellCommandRunner::DEFAULT_SHELL_VERBOSITY], $env),
            $input,
            $timeout,
        );
        $process->setIdleTimeout($idleTimeout);

        return $process;
    }
}
