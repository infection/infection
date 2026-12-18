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

namespace Infection\Tests\PhpParser;

use Infection\PhpParser\InfectionPrettyPrinter;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\CloningVisitor;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\Assert;

#[CoversClass(InfectionPrettyPrinter::class)]
final class InfectionPrettyPrinterTest extends TestCase
{
    public static function mutatedStringProvider(): iterable
    {
        // https://github.com/infection/infection/issues/3730
        yield 'it keeps the canonical escaping of the original string' => [
            'code' => <<<'PHP'
                preg_match('/(?:.*controller\\\\|.*controllers\\\\)([\w\\\\]+)controller$/iU', '', $m);
                PHP,
            'mutatedValue' => <<<'TXT'
                /(?:.*controller\\|.*controllers\\)([\w\\]+)controller$/i
                TXT,
            'expectedCode' => <<<'PHP'
                preg_match('/(?:.*controller\\\\|.*controllers\\\\)([\w\\\\]+)controller$/i', '', $m);
                PHP,
        ];

        // https://github.com/infection/infection/issues/2977
        yield 'it keeps the non-canonical escaping of the original string' => [
            'code' => <<<'PHP'
                preg_match('/(?:.*controller\\\|.*controllers\\\)([\w\\\]+)controller$/iU', '', $m);
                PHP,
            'mutatedValue' => <<<'TXT'
                /(?:.*controller\\|.*controllers\\)([\w\\]+)controller$/i
                TXT,
            'expectedCode' => <<<'PHP'
                preg_match('/(?:.*controller\\\|.*controllers\\\)([\w\\\]+)controller$/i', '', $m);
                PHP,
        ];

        yield 'it escapes quotes and a trailing backslash' => [
            'code' => <<<'PHP'
                throw new LogicException('Expected a class from App\\');
                PHP,
            'mutatedValue' => <<<'TXT'
                Can't find a class in App\
                TXT,
            'expectedCode' => <<<'PHP'
                throw new LogicException('Can\'t find a class in App\\');
                PHP,
        ];

        yield 'it keeps a double-quoted string double-quoted' => [
            'code' => <<<'PHP'
                preg_match("/a\\\\|b/i", '', $m);
                PHP,
            'mutatedValue' => <<<'TXT'
                /a\\|b/
                TXT,
            'expectedCode' => <<<'PHP'
                preg_match("/a\\\\|b/", '', $m);
                PHP,
        ];
    }

    #[DataProvider('mutatedStringProvider')]
    public function test_it_prints_a_mutated_string(string $code, string $mutatedValue, string $expectedCode): void
    {
        $parser = (new ParserFactory())->createForHostVersion();

        $originalStatements = $parser->parse("<?php\n\n{$code}\n");
        $this->assertNotNull($originalStatements);

        $statements = (new NodeTraverser(new CloningVisitor()))->traverse($originalStatements);
        $string = (new NodeFinder())->findFirstInstanceOf($statements, Node\Scalar\String_::class);
        $this->assertNotNull($string);
        $string->value = $mutatedValue;

        $printedCode = (new InfectionPrettyPrinter())->printFormatPreserving(
            $statements,
            $originalStatements,
            $parser->getTokens(),
        );

        $this->assertSame("<?php\n\n{$expectedCode}\n", $printedCode);
    }

    /**
     * @param callable(Node\Expr): Node\Expr $mutate
     */
    #[DataProvider('mutatedExpressionProvider')]
    public function test_it_keeps_the_parentheses_of_operands(
        string $code,
        callable $mutate,
        string $expectedCode,
    ): void {
        $parser = (new ParserFactory())->createForHostVersion();

        $originalStatements = $parser->parse("<?php\n\n{$code};\n");
        Assert::notNull($originalStatements);

        $statements = (new NodeTraverser(new CloningVisitor()))->traverse($originalStatements);
        Assert::isInstanceOf($statements[0], Node\Stmt\Expression::class);
        $statements[0]->expr = $mutate($statements[0]->expr);

        $printedCode = (new InfectionPrettyPrinter())->printFormatPreserving(
            $statements,
            $originalStatements,
            $parser->getTokens(),
        );

        $this->assertSame("<?php\n\n{$expectedCode};\n", $printedCode);
    }

    /**
     * @return iterable<string, array{string, callable(Node\Expr): Node\Expr, string}>
     */
    public static function mutatedExpressionProvider(): iterable
    {
        $toNotIdentical = static function (Node\Expr $node): Node\Expr {
            Assert::isInstanceOf($node, Node\Expr\BinaryOp::class);

            return new Node\Expr\BinaryOp\NotIdentical($node->left, $node->right);
        };

        yield 'operands with the same precedence' => [
            '(null === $a) === (null  ===  $b)',
            $toNotIdentical,
            '(null === $a) !== (null  ===  $b)',
        ];

        yield 'operands with lower precedence' => [
            '($a  && $b) === ($c ?? $d)',
            $toNotIdentical,
            '($a  && $b) !== ($c ?? $d)',
        ];

        yield 'assignment on the left-hand side' => [
            '($row = $result->fetch()) === false',
            $toNotIdentical,
            '($row = $result->fetch()) !== false',
        ];

        yield 'assignment on the right-hand side' => [
            'false === ($row = $result->fetch())',
            $toNotIdentical,
            'false !== $row = $result->fetch()',
        ];

        yield 'operands with higher precedence' => [
            '$a  +  1 === (int)  $b',
            $toNotIdentical,
            '$a  +  1 !== (int)  $b',
        ];

        yield 'operands which are not operators' => [
            '($a) === ($b->foo())',
            $toNotIdentical,
            '$a !== $b->foo()',
        ];

        yield 'ternary and instanceof' => [
            '($a ? 1  :  2) === (!$b instanceof  Foo)',
            $toNotIdentical,
            '($a ? 1  :  2) !== !$b instanceof  Foo',
        ];

        yield 'ternary on the right-hand side' => [
            '$a === ($b ? 1  :  2)',
            $toNotIdentical,
            '$a !== ($b ? 1  :  2)',
        ];

        yield 'instanceof on the right-hand side' => [
            '$a * ($b instanceof  Foo)',
            static function (Node\Expr $node): Node\Expr {
                Assert::isInstanceOf($node, Node\Expr\BinaryOp::class);

                return new Node\Expr\BinaryOp\Pow($node->left, $node->right);
            },
            '$a ** ($b instanceof  Foo)',
        ];

        yield 'new operand' => [
            '($a && $b) === $c',
            static function (Node\Expr $node): Node\Expr {
                Assert::isInstanceOf($node, Node\Expr\BinaryOp::class);
                Assert::isInstanceOf($node->left, Node\Expr\BinaryOp::class);

                return new Node\Expr\BinaryOp\Identical(
                    new Node\Expr\BinaryOp\BooleanOr($node->left->left, $node->left->right),
                    $node->right,
                );
            },
            '($a || $b) === $c',
        ];

        yield 'operand without parentheses in the original source' => [
            '$a || $b  ||  $c',
            static function (Node\Expr $node): Node\Expr {
                Assert::isInstanceOf($node, Node\Expr\BinaryOp::class);

                return new Node\Expr\BinaryOp\BooleanAnd($node->left, $node->right);
            },
            '$a || $b && $c',
        ];

        yield 'left associative operator' => [
            '$a - ($b  -  $c)',
            static function (Node\Expr $node): Node\Expr {
                Assert::isInstanceOf($node, Node\Expr\BinaryOp::class);

                return new Node\Expr\BinaryOp\Plus($node->left, $node->right);
            },
            '$a + ($b  -  $c)',
        ];

        yield 'operand which was a call argument' => [
            'foo($a  ||  $b) && $c',
            static function (Node\Expr $node): Node\Expr {
                Assert::isInstanceOf($node, Node\Expr\BinaryOp::class);
                Assert::isInstanceOf($node->left, Node\Expr\FuncCall::class);

                return new Node\Expr\BinaryOp\BooleanAnd($node->left->getArgs()[0]->value, $node->right);
            },
            '($a  ||  $b) && $c',
        ];

        yield 'operand which cannot be copied from the original source' => [
            '(include  "a.php") === false',
            static function (Node\Expr $node): Node\Expr {
                Assert::isInstanceOf($node, Node\Expr\BinaryOp::class);
                Assert::isInstanceOf($node->left, Node\Expr\Include_::class);
                $node->left->type = Node\Expr\Include_::TYPE_REQUIRE;

                return new Node\Expr\BinaryOp\NotIdentical($node->left, $node->right);
            },
            '(require "a.php") !== false',
        ];
    }

    public function test_it_closes_the_php_tag_before_the_inline_html_of_a_new_parent(): void
    {
        $parser = (new ParserFactory())->createForHostVersion();

        $originalStatements = $parser->parse('<?php if ($a) { ?>foo<?php }');
        Assert::notNull($originalStatements);

        $statements = (new NodeTraverser(new CloningVisitor()))->traverse($originalStatements);
        Assert::isInstanceOf($statements[0], Node\Stmt\If_::class);

        $printedCode = (new InfectionPrettyPrinter())->printFormatPreserving(
            [new Node\Stmt\While_($statements[0]->cond, $statements[0]->stmts)],
            $originalStatements,
            $parser->getTokens(),
        );

        $this->assertSame("<?php while (\$a) {\n    ?>foo<?php \n}", $printedCode);
    }

    public function test_it_does_not_add_parentheses_twice_without_the_original_tokens(): void
    {
        $parser = (new ParserFactory())->createForHostVersion();
        $statements = $parser->parse('<?php ($a && $b) === $c;');
        Assert::notNull($statements);

        $statements = (new NodeTraverser(new CloningVisitor()))->traverse($statements);

        $this->assertSame('($a && $b) === $c;', (new InfectionPrettyPrinter())->prettyPrint($statements));
    }
}
