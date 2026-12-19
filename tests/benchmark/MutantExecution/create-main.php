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

namespace Infection\Benchmark\MutantExecution;

use Closure;
use Infection\Metrics\ResultsCollector;
use Infection\Mutant\Mutant;
use Infection\Process\MutantProcess;
use Infection\Process\MutantProcessContainer;
use Infection\Process\Runner\ParallelProcessRunner;
use Infection\Tests\Mutant\MutantBuilder;
use Symfony\Component\Process\Process;

/**
 * @param array{stdout: non-negative-int, stderr: non-negative-int} $firstAttempt
 * @param array{stdout: non-negative-int, stderr: non-negative-int}|null $followUp
 *
 * @return Closure(positive-int): ResultsCollector
 */
$createMain = static function (array $firstAttempt, ?array $followUp): Closure {
    $createProcessWithOutput = static fn (int $stdoutBytes, int $stderrBytes): Process => new Process([
        'sh',
        '-c',
        'printf "%.*d" "$1" 0 && printf "%.*d" "$2" 0 >&2',
        'printf',
        (string) $stdoutBytes,
        (string) $stderrBytes,
    ]);

    $createMutantProcessAttempt = static fn (Mutant $mutant, int $stdout, int $stderr, bool $includeErrorOutput): MutantProcess => new MutantProcess(
        $createProcessWithOutput($stdout, $stderr),
        $mutant,
        'Benchmark',
        new BenchmarkDetectionStatusResolver(),
        $includeErrorOutput,
    );

    /**
     * @return iterable<MutantProcessContainer>
     */
    $evaluations = static function (int $count) use ($createMutantProcessAttempt, $firstAttempt, $followUp): iterable {
        for ($i = 0; $i < $count; ++$i) {
            $mutant = MutantBuilder::withCompleteTestData()->build();
            $evaluation = MutantProcessContainer::from(
                $mutant,
                static fn (): MutantProcess => $createMutantProcessAttempt($mutant, $firstAttempt['stdout'], $firstAttempt['stderr'], false),
            );

            if ($followUp !== null) {
                $evaluation->append(
                    static fn (): MutantProcess => $createMutantProcessAttempt($mutant, $followUp['stdout'], $followUp['stderr'], true),
                );
            }

            yield $evaluation;
        }
    };

    return static function (int $count) use ($evaluations): ResultsCollector {
        $collector = new ResultsCollector();
        $runner = new ParallelProcessRunner(1, poll: 0);

        foreach ($runner->run($evaluations($count)) as $evaluation) {
            $collector->collect($evaluation->getMutantExecutionResult());
        }

        return $collector;
    };
};

return $createMain;
