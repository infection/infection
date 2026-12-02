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

namespace Infection\Mutator;

use function array_diff_key;
use function array_flip;
use Infection\Mutation\Mutation;
use Infection\Mutator\IgnoreUsage\IgnoreUsageTracker;
use Infection\PhpParser\MutatedNode;
use Infection\PhpParser\Visitor\AddTestsVisitor;
use Infection\PhpParser\Visitor\ExcludeIgnoredMutatorsVisitor;
use Infection\PhpParser\Visitor\ExcludeIgnoredNodesVisitor;
use Infection\PhpParser\Visitor\LabelNodesAsEligibleVisitor;
use Infection\Source\Exception\NoSourceFound;
use PhpParser\Node;
use PhpParser\Token;
use Throwable;
use Webmozart\Assert\Assert;

/**
 * @internal
 * @final
 */
class NodeMutationGenerator
{
    private const string IGNORE_ANNOTATION = '@infection-ignore';

    private const string IGNORE_ALL_ANNOTATION = '@infection-ignore-all';

    /**
     * @param array<string, Mutator<Node>> $mutatorsByName Mutators keyed by their names.
     * @param Node[] $fileNodes
     * @param Token[] $originalFileTokens
     */
    public function __construct(
        private readonly array $mutatorsByName,
        private readonly string $filePath,
        private readonly array $fileNodes,
        private readonly array $originalFileTokens,
        private readonly string $originalFileContent,
        private readonly IgnoreUsageTracker $ignoreUsageTracker,
    ) {
        Assert::allIsInstanceOf($mutatorsByName, Mutator::class);
    }

    /**
     * @throws NoSourceFound
     *
     * @return iterable<Mutation>
     */
    public function generate(Node $node): iterable
    {
        if ($this->ignoreUsageTracker->enabled) {
            $this->trackIgnoreUsage($node);
        }

        if (!LabelNodesAsEligibleVisitor::isEligible($node)) {
            return;
        }

        foreach ($this->getNonIgnoredMutators($node) as $mutator) {
            yield from $this->generateForMutator($node, $mutator);
        }
    }

    /**
     * @return array<string, Mutator<Node>>
     */
    private function getNonIgnoredMutators(Node $node): array
    {
        $ignoredMutators = ExcludeIgnoredMutatorsVisitor::getIgnoredMutators($node);

        if ($ignoredMutators === []) {
            // False positive: this mutation affects performance without changing behaviour.
            // @infection-ignore ReturnRemoval
            return $this->mutatorsByName;
        }

        return array_diff_key(
            $this->mutatorsByName,
            array_flip($ignoredMutators),
        );
    }

    /**
     * Records the ignores that prevent a mutation of this node. A mutation is prevented when a
     * mutator could mutate the node but an ignore excludes it: every ignore excluding it is
     * recorded, not only the first one.
     */
    private function trackIgnoreUsage(Node $node): void
    {
        $ignoreAllLines = ExcludeIgnoredNodesVisitor::getIgnoreAllLines($node);
        $ignoredMutatorLines = ExcludeIgnoredMutatorsVisitor::getIgnoredMutatorLines($node);

        foreach ($ignoreAllLines as $line) {
            $this->ignoreUsageTracker->declareAnnotation($this->filePath, $line, self::IGNORE_ALL_ANNOTATION);
        }

        foreach ($ignoredMutatorLines as $mutatorName => $lines) {
            foreach ($lines as $line) {
                $this->ignoreUsageTracker->declareAnnotation($this->filePath, $line, self::IGNORE_ANNOTATION . ' ' . $mutatorName);
            }
        }

        // Patterns are only checked on eligible nodes: on the others, no mutation would be
        // generated anyway, so the pattern does not prevent one.
        $isEligible = LabelNodesAsEligibleVisitor::isEligible($node);

        foreach ($this->mutatorsByName as $mutatorName => $mutator) {
            $matchingPatterns = $isEligible && $mutator instanceof IgnoreMutator
                ? $mutator->findMatchingIgnorePatterns($node)
                : [];

            foreach ($matchingPatterns as $pattern) {
                $this->ignoreUsageTracker->matchPattern(IgnoreUsageTracker::IGNORE_SETTING, $mutatorName, $pattern);
            }

            $lines = $isEligible ? $ignoredMutatorLines[$mutatorName] ?? [] : [];

            if ($ignoreAllLines === [] && $lines === []) {
                continue;
            }

            // A matching configured pattern already proves the decorated mutator can mutate the
            // node. Without one, ask the mutator: an annotation only prevents a mutation when
            // the mutator could have mutated the node.
            if ($matchingPatterns === [] && !$mutator->canMutate($node)) {
                continue;
            }

            foreach ($ignoreAllLines as $line) {
                $this->ignoreUsageTracker->matchAnnotation($this->filePath, $line, self::IGNORE_ALL_ANNOTATION);
            }

            foreach ($lines as $line) {
                $this->ignoreUsageTracker->matchAnnotation($this->filePath, $line, self::IGNORE_ANNOTATION . ' ' . $mutatorName);
            }
        }
    }

    /**
     * @param Mutator<Node> $mutator
     *
     * @return iterable<Mutation>
     */
    private function generateForMutator(Node $node, Mutator $mutator): iterable
    {
        try {
            if (!$mutator->canMutate($node)) {
                return;
            }
        } catch (Throwable $throwable) {
            throw InvalidMutator::create(
                $this->filePath,
                $mutator->getName(),
                $throwable,
            );
        }

        $mutationByMutatorIndex = 0;

        foreach ($mutator->mutate($node) as $mutatedNode) {
            yield new Mutation(
                $this->filePath,
                $this->fileNodes,
                $mutator::class,
                $mutator->getName(),
                $node->getAttributes(),
                $node::class,
                MutatedNode::wrap($mutatedNode),
                $mutationByMutatorIndex,
                AddTestsVisitor::getTests($node),
                $this->originalFileTokens,
                $this->originalFileContent,
            );

            ++$mutationByMutatorIndex;
        }
    }
}
