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

namespace Infection\PhpParser;

use function array_key_exists;
use Override;
use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Scalar\String_;
use PhpParser\PrettyPrinter\Standard;
use PhpParser\PrettyPrinterAbstract;
use function Safe\preg_replace;
use function str_starts_with;
use function strtr;
use function substr;

/**
 * @internal
 */
final class InfectionPrettyPrinter extends Standard
{
    /**
     * PHP-Parser adds parentheses around an operator while printing that operator. This does not
     * happen when the format is preserved, because unchanged nodes are copied from the original
     * source, and the parentheses around a node are not a part of it. So if only the parent is
     * mutated, the parentheses get lost: `($a && $b) === $c` becomes `$a && $b !== $c`, which is
     * a different expression.
     *
     * Parentheses are only restored, not added where the original source had none. A mutator that
     * replaces an operator is expected to change nothing else: `$a || $b || $c` becomes
     * `$a || $b && $c`.
     *
     * @see https://github.com/nikic/PHP-Parser/issues/1119
     */
    #[Override]
    protected function p(
        Node $node,
        int $precedence = self::MAX_PRECEDENCE,
        int $lhsPrecedence = self::MAX_PRECEDENCE,
        bool $parentFormatPreserved = false,
    ): string {
        if ($this->requiresParentheses($node, $precedence, $lhsPrecedence)
            && $this->hadParenthesesInOriginalSource($node)
        ) {
            return '(' . parent::p($node, parentFormatPreserved: $parentFormatPreserved) . ')';
        }

        return parent::p($node, $precedence, $lhsPrecedence, $parentFormatPreserved);
    }

    /**
     * A mutated string keeps the attributes of the original one, including its raw value.
     * When the original source used PHP-Parser's own escaping (canonical '\\\\|'), print the
     * mutated string the same way, so the diff only shows what the mutator changed.
     */
    #[Override]
    protected function pScalar_String(String_ $node): string
    {
        /** @var string $rawValue */
        $rawValue = $node->getAttribute('rawValue', '');

        if ($node->getAttribute('kind') === String_::KIND_SINGLE_QUOTED && str_starts_with($rawValue, "'")) {
            $originalValue = strtr(substr($rawValue, 1, -1), ['\\\\' => '\\', '\\\'' => "'"]);

            if (parent::pSingleQuotedString($originalValue) === $rawValue) {
                return parent::pSingleQuotedString($node->value);
            }
        }

        return parent::pScalar_String($node);
    }

    /**
     * Prints a single-quoted string using minimal escaping.
     *
     * PHP-Parser's default regex also escapes a backslash when it is preceded by
     * another backslash (the (?<=\\)\\ alternative), to avoid producing odd-looking
     * three-backslash sequences. That extra rule changes non-canonical but valid
     * source like '\\\|' (3 backslashes) to '\\\\|' (4 backslashes), making mutation
     * diffs noisier than necessary. Dropping that rule keeps the original encoding.
     */
    #[Override]
    protected function pSingleQuotedString(string $string): string
    {
        return "'" . preg_replace('/\'|\\\\(?=[\'\\\\]|$)/', '\\\\$0', $string) . "'";
    }

    /**
     * Infix and postfix operators compare their precedence with the one of the parent operator,
     * prefix operators only need parentheses on the left-hand side of another operator.
     *
     * @see PrettyPrinterAbstract::pInfixOp()
     * @see PrettyPrinterAbstract::pPostfixOp()
     * @see PrettyPrinterAbstract::pPrefixOp()
     */
    private function requiresParentheses(Node $node, int $precedence, int $lhsPrecedence): bool
    {
        if (!array_key_exists($node::class, $this->precedenceMap)) {
            return false;
        }

        $parentPrecedence = $node instanceof BinaryOp || $node instanceof Ternary || $node instanceof Instanceof_
            ? $precedence
            : $lhsPrecedence;

        return $this->precedenceMap[$node::class][0] >= $parentPrecedence;
    }

    private function hadParenthesesInOriginalSource(Node $node): bool
    {
        /** @var Node|null $originalNode */
        $originalNode = $node->getAttribute('origNode');

        // There are no original tokens when the format is not preserved
        // @phpstan-ignore method.internalClass (PHP-Parser exposes the token stream to printers through this property.)
        return $originalNode !== null && $this->origTokens?->haveParens(
            $originalNode->getStartTokenPos(),
            $originalNode->getEndTokenPos(),
        ) === true;
    }
}
