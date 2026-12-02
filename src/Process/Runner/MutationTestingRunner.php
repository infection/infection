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

namespace Infection\Process\Runner;

use function array_key_exists;
use function in_array;
use Infection\Differ\DiffSourceCodeMatcher;
use Infection\Event\EventDispatcher\EventDispatcher;
use Infection\Event\Events\MutationAnalysis\MutationEvaluation\MutantProcessWasFinished;
use Infection\Event\Events\MutationAnalysis\MutationEvaluation\MutationEvaluationWasStarted;
use Infection\Event\Events\MutationAnalysis\MutationTestingWasFinished;
use Infection\Event\Events\MutationAnalysis\MutationTestingWasStarted;
use Infection\Framework\Iterable\IterableCounter;
use Infection\Mutant\Mutant;
use Infection\Mutant\MutantExecutionResult;
use Infection\Mutant\MutantFactory;
use Infection\Mutation\Mutation;
use Infection\Mutator\IgnoreUsage\IgnoreUsageTracker;
use Infection\Process\MutantProcessContainer;
use Infection\TestFramework\Contracts\TestFramework;
use function Pipeline\take;
use Symfony\Component\Filesystem\Filesystem;

/**
 * @internal
 * @final
 */
class MutationTestingRunner
{
    /**
     * @param array<string, array<int, string>> $ignoreSourceCodeMutatorsMap
     * @param list<non-empty-string> $mutantIds
     */
    public function __construct(
        private readonly TestFramework $testFramework,
        private readonly MutantFactory $mutantFactory,
        private readonly ProcessRunner $processRunner,
        private readonly EventDispatcher $eventDispatcher,
        private readonly Filesystem $fileSystem,
        private readonly DiffSourceCodeMatcher $diffSourceCodeMatcher,
        private readonly bool $runConcurrently,
        private readonly float $timeout,
        private readonly IgnoreUsageTracker $ignoreUsageTracker,
        private readonly array $ignoreSourceCodeMutatorsMap,
        private readonly array $mutantIds = [],
    ) {
    }

    /**
     * @param iterable<Mutation> $mutations
     */
    public function run(iterable $mutations): void
    {
        $numberOfMutants = IterableCounter::bufferAndCountIfNeeded($mutations, $this->runConcurrently);
        $this->eventDispatcher->dispatch(new MutationTestingWasStarted($numberOfMutants, $this->processRunner));

        $processContainers = take($mutations)
            ->stream()
            ->filter($this->ignoredByMutantId(...))
            // Emitting the start of the event must be done _after_ checking the mutant ID
            // as the latter does not dispatch any finished event.
            ->tap($this->emitEvaluationStarted(...))
            ->cast($this->mutationToMutant(...))
            ->filter($this->ignoredByRegex(...))
            ->filter($this->uncoveredByTest(...))
            ->filter($this->takingTooLong(...))
            ->tap($this->materializeMutant(...))
            ->cast($this->testFramework->test(...))
        ;

        take($this->processRunner->run($processContainers))
            ->cast(self::containerToFinishedEvent(...))
            ->each($this->eventDispatcher->dispatch(...))
        ;

        $this->eventDispatcher->dispatch(new MutationTestingWasFinished());
    }

    private function mutationToMutant(Mutation $mutation): Mutant
    {
        return $this->mutantFactory->create($mutation);
    }

    private function emitEvaluationStarted(Mutation $mutation): void
    {
        $this->eventDispatcher->dispatch(
            new MutationEvaluationWasStarted($mutation),
        );
    }

    private function ignoredByMutantId(Mutation $mutation): bool
    {
        if ($this->mutantIds === []) {
            return true;
        }

        return in_array($mutation->getHash(), $this->mutantIds, true);
    }

    private function ignoredByRegex(Mutant $mutant): bool
    {
        $mutatorName = $mutant->getMutation()->getMutatorName();

        if (!array_key_exists($mutatorName, $this->ignoreSourceCodeMutatorsMap)) {
            return true;
        }

        $isIgnored = false;

        foreach ($this->ignoreSourceCodeMutatorsMap[$mutatorName] as $sourceCodeRegex) {
            if (!$this->diffSourceCodeMatcher->matches($mutant->getDiff()->get(), $sourceCodeRegex)) {
                continue;
            }

            $isIgnored = true;

            // Without tracking, the first match is enough. With tracking, every regex excluding
            // the mutant is used, so the remaining ones are checked too.
            if (!$this->ignoreUsageTracker->enabled) {
                break;
            }

            $this->ignoreUsageTracker->matchPattern(
                IgnoreUsageTracker::IGNORE_SOURCE_CODE_BY_REGEX_SETTING,
                $mutatorName,
                $sourceCodeRegex,
            );
        }

        if (!$isIgnored) {
            return true;
        }

        $this->eventDispatcher->dispatch(new MutantProcessWasFinished(
            MutantExecutionResult::createFromIgnoredMutant($mutant),
        ));

        return false;
    }

    private function uncoveredByTest(Mutant $mutant): bool
    {
        // It's a proxy call to Mutation, can be done one stage up
        if ($mutant->isCoveredByTest()) {
            return true;
        }

        $this->eventDispatcher->dispatch(new MutantProcessWasFinished(
            MutantExecutionResult::createFromNonCoveredMutant($mutant),
        ));

        return false;
    }

    private function takingTooLong(Mutant $mutant): bool
    {
        // any test running within the timeout may still kill the mutant, so we skip only when all of them are too slow.
        if ($mutant->getMutation()->getShortestTestExecutionTime() < $this->timeout) {
            return true;
        }

        $this->eventDispatcher->dispatch(new MutantProcessWasFinished(
            MutantExecutionResult::createFromTimeSkippedMutant($mutant),
        ));

        return false;
    }

    private function materializeMutant(Mutant $mutant): void
    {
        $this->fileSystem->dumpFile(
            $mutant->getFilePath(),
            $mutant->getMutatedCode()->get(),
        );
    }

    private static function containerToFinishedEvent(MutantProcessContainer $container): MutantProcessWasFinished
    {
        return new MutantProcessWasFinished($container->getCurrent()->getMutantExecutionResult());
    }
}
