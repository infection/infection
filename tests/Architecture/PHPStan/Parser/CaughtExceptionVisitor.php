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

namespace Infection\Tests\Architecture\PHPStan\Parser;

use function array_pop;
use function end;
use Override;
use PhpParser\Node;
use PhpParser\NodeVisitorAbstract;

final class CaughtExceptionVisitor extends NodeVisitorAbstract
{
    public const string ATTRIBUTE = 'infection.caughtException';

    /**
     * @var list<Node>
     */
    private array $scopes = [];

    #[Override]
    public function beforeTraverse(array $nodes): null
    {
        $this->scopes = [];

        return null;
    }

    #[Override]
    public function enterNode(Node $node): null
    {
        if (self::startsScope($node)) {
            $this->scopes[] = $node;
        }

        if ($node instanceof Node\Expr\Throw_) {
            $scope = end($this->scopes);

            if ($scope instanceof Node\Stmt\Catch_) {
                $node->setAttribute(self::ATTRIBUTE, $scope->var?->name);
            }
        }

        return null;
    }

    #[Override]
    public function leaveNode(Node $node): null
    {
        if (self::startsScope($node)) {
            array_pop($this->scopes);
        }

        return null;
    }

    private static function startsScope(Node $node): bool
    {
        return $node instanceof Node\Stmt\Catch_
            || $node instanceof Node\FunctionLike
            || $node instanceof Node\Stmt\ClassLike;
    }
}
