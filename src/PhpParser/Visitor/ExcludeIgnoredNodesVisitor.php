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

namespace Infection\PhpParser\Visitor;

use function array_column;
use function array_key_last;
use function array_pop;
use PhpParser\Node;
use PhpParser\NodeVisitorAbstract;
use function strpos;
use function substr;
use function substr_count;

/**
 * Marks the nodes annotated with `@infection-ignore-all`, and their descendants, as ineligible.
 *
 * @internal
 */
final class ExcludeIgnoredNodesVisitor extends NodeVisitorAbstract
{
    /**
     * Lines of the `@infection-ignore-all` annotations excluding the node: its own and the ones
     * of its ancestors. Used to report the annotations that excluded no mutation.
     */
    public const string IGNORE_ALL_LINES = 'ignoreAllLines';

    private const string IGNORE_ALL_MUTATIONS_ANNOTATION = '@infection-ignore-all';

    /**
     * Annotated nodes the traversal is currently in, outermost first, with their annotation line.
     *
     * @var list<array{Node, int}>
     */
    private array $annotatedNodes = [];

    public function beforeTraverse(array $nodes): ?array
    {
        $this->annotatedNodes = [];

        return null;
    }

    public function enterNode(Node $node): ?Node
    {
        $annotationLine = self::findAnnotationLine($node);

        if ($annotationLine !== null) {
            $this->annotatedNodes[] = [$node, $annotationLine];
        }

        if ($this->annotatedNodes === []) {
            return null;
        }

        LabelNodesAsEligibleVisitor::markAsIneligible($node);
        $node->setAttribute(self::IGNORE_ALL_LINES, array_column($this->annotatedNodes, 1));

        return null;
    }

    public function leaveNode(Node $node): ?Node
    {
        $lastKey = array_key_last($this->annotatedNodes);

        if ($lastKey !== null && $this->annotatedNodes[$lastKey][0] === $node) {
            array_pop($this->annotatedNodes);
        }

        return null;
    }

    /**
     * @return list<int>
     */
    public static function getIgnoreAllLines(Node $node): array
    {
        /** @var list<int> $lines */
        $lines = $node->getAttribute(self::IGNORE_ALL_LINES, []);

        return $lines;
    }

    private static function findAnnotationLine(Node $node): ?int
    {
        foreach ($node->getComments() as $comment) {
            $text = $comment->getText();
            $position = strpos($text, self::IGNORE_ALL_MUTATIONS_ANNOTATION);

            if ($position !== false) {
                return $comment->getStartLine() + substr_count(substr($text, 0, $position), "\n");
            }
        }

        return null;
    }
}
