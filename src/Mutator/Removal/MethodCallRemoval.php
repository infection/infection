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

use Infection\Mutator\Definition;
use Infection\Mutator\GetMutatorName;
use Infection\Mutator\Mutator;
use Infection\Mutator\MutatorCategory;
use Override;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;

/**
 * @internal
 *
 * @implements Mutator<Node\Stmt\Expression>
 */
final class MethodCallRemoval implements Mutator
{
    use GetMutatorName;

    #[Override]
    public static function getDefinition(): Definition
    {
        return new Definition(
            'Removes the method call.',
            MutatorCategory::SEMANTIC_REDUCTION,
            null,
            <<<'DIFF'
                - $this->fooBar();
                DIFF,
        );
    }

    /**
     * @psalm-mutation-free
     *
     * @return iterable<Node\Stmt\Nop>
     */
    #[Override]
    public function mutate(Node $node): iterable
    {
        yield new Node\Stmt\Nop();
    }

    #[Override]
    public function canMutate(Node $node): bool
    {
        if (!$node instanceof Node\Stmt\Expression) {
            return false;
        }

        if (!$node->expr instanceof Node\Expr\MethodCall
            && !$node->expr instanceof Node\Expr\NullsafeMethodCall
            && !$node->expr instanceof Node\Expr\StaticCall
        ) {
            return false;
        }

        // Removing the call would also remove the assignment, leaving the variable undefined further down
        return !self::containsAssignment($node->expr);
    }

    private static function containsAssignment(Node $node): bool
    {
        $visitor = new class extends NodeVisitorAbstract {
            public bool $found = false;

            #[Override]
            public function enterNode(Node $node): ?int
            {
                // Closures and arrow functions have their own variable scope
                if ($node instanceof Node\FunctionLike) {
                    return NodeVisitor::DONT_TRAVERSE_CHILDREN;
                }

                if (!$node instanceof Node\Expr\Assign
                    && !$node instanceof Node\Expr\AssignOp
                    && !$node instanceof Node\Expr\AssignRef
                ) {
                    return null;
                }

                $this->found = true;

                return NodeVisitor::STOP_TRAVERSAL;
            }
        };

        (new NodeTraverser($visitor))->traverse([$node]);

        return $visitor->found;
    }
}
