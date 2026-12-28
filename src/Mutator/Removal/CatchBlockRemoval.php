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

namespace Infection\Mutator\Removal;

use function count;
use Infection\Mutator\Definition;
use Infection\Mutator\GetMutatorName;
use Infection\Mutator\Mutator;
use Infection\Mutator\MutatorCategory;
use Infection\Mutator\NodeAttributes;
use Override;
use PhpParser\Node;

/**
 * @internal
 *
 * @implements Mutator<Node\Stmt\TryCatch>
 */
final class CatchBlockRemoval implements Mutator
{
    use GetMutatorName;

    private const int MIN_CATCH_COUNT_TO_MUTATE = 2;

    #[Override]
    public static function getDefinition(): Definition
    {
        return new Definition(
            'Removes `catch` block when more than one defined in `try-catch`.',
            MutatorCategory::SEMANTIC_REDUCTION,
            remedies: null,
            diff: <<<'DIFF'
                try {
                    $callback();
                - } catch (\DomainException $ex) {
                -     $logger->log($ex);
                } catch (\LogicException $e) {
                    throw $e;
                }
                DIFF,
        );
    }

    #[Override]
    public function canMutate(Node $node): bool
    {
        if (!$node instanceof Node\Stmt\TryCatch || count($node->catches) < self::MIN_CATCH_COUNT_TO_MUTATE) {
            return false;
        }

        foreach ($node->catches as $catch) {
            if ($catch->stmts !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @psalm-mutation-free
     *
     * @return iterable<Node\Stmt\TryCatch>
     */
    #[Override]
    public function mutate(Node $node): iterable
    {
        foreach ($node->catches as $i => $catch) {
            if (!$this->hasAtLeastOneNonNopStatements(...$catch->stmts)) {
                continue;
            }

            $catches = $node->catches;

            unset($catches[$i]);

            yield new Node\Stmt\TryCatch($node->stmts, $catches, $node->finally, NodeAttributes::getAllExceptOriginalNode($node));
        }
    }

    private function hasAtLeastOneNonNopStatements(Node\Stmt ...$stmts): bool
    {
        foreach ($stmts as $stmt) {
            if (!$stmt instanceof Node\Stmt\Nop) {
                return true;
            }
        }

        return false;
    }
}
