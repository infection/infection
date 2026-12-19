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

namespace Infection\Tests\AutoReview\Rector\CountArrayToEmptyArrayComparisonRector;

use Override;
use PhpParser\Node;
use Rector\Rector\AbstractRector;
use function count;

/**
 * Enforces the project's preference for explicit empty-array comparisons.
 * Only native array types qualify: Countable objects need their count() method.
 *
 * Adapted from Rector's original rule, with Infection specific argument checks.
 *
 * @see https://github.com/rectorphp/rector-src/blob/2f5b100964eb8986591b282c852c8e1a1d5233e4/rules/CodingStyle/Rector/FuncCall/CountArrayToEmptyArrayComparisonRector.php
 */
final class CountArrayToEmptyArrayComparisonRector extends AbstractRector
{
    /**
     * @return array<class-string<Node>>
     */
    #[Override]
    public function getNodeTypes(): array
    {
        return [
            Node\Expr\BinaryOp\Identical::class,
            Node\Expr\BinaryOp\NotIdentical::class,
            Node\Expr\BinaryOp\Greater::class,
            Node\Expr\BinaryOp\Smaller::class,
            Node\Expr\BooleanNot::class,
            Node\Stmt\If_::class,
            Node\Stmt\ElseIf_::class,
        ];
    }

    #[Override]
    public function refactor(Node $node): ?Node
    {
        return match (true) {
            $node instanceof Node\Stmt\If_,
            $node instanceof Node\Stmt\ElseIf_ => $this->refactorCondition($node),
            $node instanceof Node\Expr\BooleanNot => $this->refactorNegatedCount($node),
            $node instanceof Node\Expr\BinaryOp\Identical,
            $node instanceof Node\Expr\BinaryOp\NotIdentical => $this->refactorEqualityComparison($node),
            $node instanceof Node\Expr\BinaryOp\Greater,
            $node instanceof Node\Expr\BinaryOp\Smaller => $this->refactorPositiveCountComparison($node),
            default => null,
        };
    }

    private function refactorCondition(Node\Stmt\If_|Node\Stmt\ElseIf_ $node): Node\Stmt\If_|Node\Stmt\ElseIf_|null
    {
        $array = $this->matchCountedArray($node->cond);

        if ($array === null) {
            return null;
        }

        $node->cond = new Node\Expr\BinaryOp\NotIdentical(
            $array,
            new Node\Expr\Array_(),
        );

        return $node;
    }

    private function refactorNegatedCount(Node\Expr\BooleanNot $node): ?Node\Expr\BinaryOp\Identical
    {
        $array = $this->matchCountedArray($node->expr);

        if ($array === null) {
            return null;
        }

        return new Node\Expr\BinaryOp\Identical(
            $array,
            new Node\Expr\Array_(),
        );
    }

    private function refactorEqualityComparison(Node\Expr\BinaryOp\Identical|Node\Expr\BinaryOp\NotIdentical $node): Node\Expr\BinaryOp\Identical|Node\Expr\BinaryOp\NotIdentical|null
    {
        $array = match (true) {
            self::isZero($node->right) => $this->matchCountedArray($node->left),
            self::isZero($node->left) => $this->matchCountedArray($node->right),
            default => null,
        };

        if ($array === null) {
            return null;
        }

        return match (true) {
            $node instanceof Node\Expr\BinaryOp\Identical => new Node\Expr\BinaryOp\Identical(
                $array,
                new Node\Expr\Array_(),
            ),
            default => new Node\Expr\BinaryOp\NotIdentical(
                $array,
                new Node\Expr\Array_(),
            ),
        };
    }

    private function refactorPositiveCountComparison(Node\Expr\BinaryOp\Greater|Node\Expr\BinaryOp\Smaller $node): ?Node\Expr\BinaryOp\NotIdentical
    {
        [
            $countExpression,
            $lowerBound,
        ] = match (true) {
            $node instanceof Node\Expr\BinaryOp\Greater => [
                $node->left,
                $node->right,
            ],
            default => [
                $node->right,
                $node->left,
            ],
        };

        if (!self::isZero($lowerBound)) {
            return null;
        }

        $array = $this->matchCountedArray($countExpression);

        if ($array === null) {
            return null;
        }

        return new Node\Expr\BinaryOp\NotIdentical(
            $array,
            new Node\Expr\Array_(),
        );
    }

    private function matchCountedArray(Node\Expr $expr): ?Node\Expr
    {
        if (!$expr instanceof Node\Expr\FuncCall) {
            return null;
        }

        if (!$this->isName($expr, 'count')) {
            return null;
        }

        if ($expr->isFirstClassCallable()) {
            return null;
        }

        $array = self::matchCountArgument($expr);

        if ($array === null) {
            return null;
        }

        $type = $this->getNativeType($array);

        if (!$type->isArray()->yes()) {
            return null;
        }

        return $array;
    }

    private static function matchCountArgument(Node\Expr\FuncCall $countCall): ?Node\Expr
    {
        $args = $countCall->getArgs();

        // Keep explicit modes: removing them could hide errors or side effects.
        if (count($args) !== 1) {
            return null;
        }

        $arg = $args[0];

        if ($arg->unpack) {
            return null;
        }

        if ($arg->name !== null && $arg->name->toString() !== 'value') {
            return null;
        }

        return $arg->value;
    }

    private static function isZero(Node\Expr $expr): bool
    {
        return $expr instanceof Node\Scalar\Int_ && $expr->value === 0;
    }
}
