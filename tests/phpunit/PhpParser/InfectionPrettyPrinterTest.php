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
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\CloningVisitor;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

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
        $string = (new NodeFinder())->findFirstInstanceOf($statements, String_::class);
        $this->assertNotNull($string);
        $string->value = $mutatedValue;

        $printedCode = (new InfectionPrettyPrinter())->printFormatPreserving(
            $statements,
            $originalStatements,
            $parser->getTokens(),
        );

        $this->assertSame("<?php\n\n{$expectedCode}\n", $printedCode);
    }
}
