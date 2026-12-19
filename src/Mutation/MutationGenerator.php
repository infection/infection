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

namespace Infection\Mutation;

use function count;
use function in_array;
use Infection\Event\EventDispatcher\EventDispatcher;
use Infection\Event\Events\MutationAnalysis\MutationGeneration\MutableFileWasProcessed;
use Infection\Event\Events\MutationAnalysis\MutationGeneration\MutationGenerationWasFinished;
use Infection\Event\Events\MutationAnalysis\MutationGeneration\MutationGenerationWasStarted;
use Infection\Mutator\Mutator;
use Infection\PhpParser\UnparsableFile;
use Infection\Source\Collector\SourceCollector;
use Infection\Source\Exception\NoSourceFound;
use Infection\TestFramework\Coverage\JUnit\TestNotFound;
use Infection\TestFramework\Coverage\Locator\Throwable\NoReportFound;
use Infection\TestFramework\Coverage\Locator\Throwable\ReportLocationThrowable;
use Infection\TestFramework\Coverage\Locator\Throwable\TooManyReportsFound;
use Infection\TestFramework\Coverage\XmlReport\InvalidCoverage;
use PhpParser\Node;
use Webmozart\Assert\Assert;

/**
 * @internal
 * @final
 */
class MutationGenerator
{
    /**
     * @param array<string, Mutator<Node>> $mutatorsByName Mutators keyed by their names.
     * @param list<non-empty-string> $mutantIds
     */
    public function __construct(
        private readonly SourceCollector $sourceCollector,
        private readonly array $mutatorsByName,
        private readonly EventDispatcher $eventDispatcher,
        private readonly FileMutationGenerator $fileMutationGenerator,
        private readonly array $mutantIds,
    ) {
        Assert::allIsInstanceOf($mutatorsByName, Mutator::class);
    }

    /**
     * @param bool $onlyCovered Mutates only covered by tests lines of code
     *
     * @throws UnparsableFile
     * @throws InvalidCoverage
     * @throws NoSourceFound
     * @throws NoReportFound
     * @throws TooManyReportsFound
     * @throws ReportLocationThrowable
     * @throws TestNotFound
     *
     * @return iterable<Mutation>
     */
    public function generate(bool $onlyCovered): iterable
    {
        $sources = $this->sourceCollector->collect();
        $numberOfFiles = count($sources);

        $this->eventDispatcher->dispatch(new MutationGenerationWasStarted($numberOfFiles));

        foreach ($sources as $source) {
            $sourceFileMutationIds = [];

            $sourceMutations = $this->fileMutationGenerator->generate(
                $source,
                $onlyCovered,
                $this->mutatorsByName,
            );

            foreach ($sourceMutations as $mutation) {
                if (!$this->isSelectedByMutantId($mutation)) {
                    continue;
                }

                $sourceFileMutationIds[] = $mutation->getHash();

                yield $mutation;
            }

            $this->eventDispatcher->dispatch(
                new MutableFileWasProcessed(
                    $source->getRealPath(),
                    $sourceFileMutationIds,
                ),
            );
        }

        $this->eventDispatcher->dispatch(new MutationGenerationWasFinished());
    }

    private function isSelectedByMutantId(Mutation $mutation): bool
    {
        if ($this->mutantIds === []) {
            return true;
        }

        return in_array($mutation->getHash(), $this->mutantIds, true);
    }
}
