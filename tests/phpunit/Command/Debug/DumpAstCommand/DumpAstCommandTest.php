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

namespace Infection\Tests\Command\Debug\DumpAstCommand;

use Infection\Command\Debug\DumpAstCommand;
use Infection\Console\Application;
use Infection\Container\Container;
use Infection\Tests\FileSystem\FileSystemTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('integration')]
#[CoversClass(DumpAstCommand::class)]
final class DumpAstCommandTest extends FileSystemTestCase
{
    /**
     * @param array<string, string|list<string>|null> $command
     */
    #[DataProvider('astProvider')]
    // CI detection disables progress independently and would hide buffered warnings.
    #[WithEnvironmentVariable('GITHUB_ACTIONS')]
    public function test_it_outputs_the_ast_of_a_file(
        array $command,
        string $expected,
        string $expectedLogs = '',
    ): void {
        $tester = $this->createCommandTester();

        $tester->execute(
            $command,
            [
                'verbosity' => OutputInterface::VERBOSITY_NORMAL,
                'interactive' => false,
                'capture_stderr_separately' => true,
            ],
        );

        $actual = $tester->getDisplay();

        $tester->assertCommandIsSuccessful();
        $this->assertSame($expected, $actual);
        $this->assertStringMatchesFormat(
            $expectedLogs,
            $tester->getErrorOutput(normalize: true),
        );
    }

    public static function astProvider(): iterable
    {
        $greeterAst = <<<'AST'
            array(
                0: Stmt_Declare(
                    declares: array(
                        0: DeclareItem(
                            key: Identifier
                            value: Scalar_Int
                        )
                    )
                )
                1: Stmt_Namespace(
                    name: Name
                    stmts: array(
                        0: Stmt_Interface(
                            name: Identifier
                            stmts: array(
                                0: Stmt_ClassMethod(
                                    name: Identifier
                                    returnType: Identifier
                                )
                            )
                        )
                    )
                )
            )
            AST;

        yield [
            [
                'file' => __DIR__ . '/Greeter.php',
                '--configuration' => __DIR__ . '/infection.json5',
            ],
            $greeterAst,
        ];

        yield 'with a deprecated file filter' => [
            [
                'file' => __DIR__ . '/Greeter.php',
                '--configuration' => __DIR__ . '/infection.json5',
                '--filter' => 'EchoGreeter.php',
            ],
            $greeterAst,
            <<<'STDERR'
                %w[WARNING] The "--filter" option is deprecated since 0.34.0 and will be removed in future versions.%wUse positional arguments instead: infection <filter>%w
                STDERR,
        ];

        yield 'with a Git file filter' => [
            [
                'file' => __DIR__ . '/Greeter.php',
                '--configuration' => __DIR__ . '/infection.json5',
                '--git-diff-filter' => 'AM',
                '--git-diff-base' => 'HEAD',
            ],
            $greeterAst,
        ];

        $returnAst = <<<'AST'
            array(
                0: Stmt_Declare(
                    declares: array(
                        0: DeclareItem(
                            key: Identifier
                            value: Scalar_Int
                        )
                    )
                )
                1: Stmt_Return(
                    expr: Expr_ConstFetch(
                        name: Name
                    )
                )
            )
            AST;

        yield 'unknown mutator alongside a known mutator' => [
            'command' => [
                'file' => __DIR__ . '/UnknownMutator.php',
                '--configuration' => __DIR__ . '/infection.json5',
            ],
            'expected' => $returnAst,
            'expectedLogs' => "[warning] Unknown mutator \"UnknownMutator\" in @infection-ignore at %s/UnknownMutator.php:37.\n",
        ];

        yield 'missing mutator names' => [
            'command' => [
                'file' => __DIR__ . '/MissingMutatorNames.php',
                '--configuration' => __DIR__ . '/infection.json5',
            ],
            'expected' => $returnAst,
            'expectedLogs' => "[warning] No mutator names in @infection-ignore at %s/MissingMutatorNames.php:37.\n",
        ];

        yield [
            [
                'file' => __DIR__ . '/EchoGreeter.php',
                '--configuration' => __DIR__ . '/infection.json5',
            ],
            <<<'AST'
                array(
                    0: Stmt_Declare(
                        declares: array(
                            0: DeclareItem(
                                key: Identifier
                                value: Scalar_Int
                            )
                        )
                    )
                    1: Stmt_Namespace(
                        name: Name
                        stmts: array(
                            0: Stmt_Class(
                                name: Identifier
                                implements: array(
                                    0: Name
                                )
                                stmts: array(
                                    0: Stmt_ClassMethod(
                                        name: Identifier
                                        returnType: Identifier
                                        stmts: array(
                                            0: Stmt_Echo(
                                                exprs: array(
                                                    0: Scalar_String
                                                )
                                            )
                                        )
                                    )
                                )
                            )
                        )
                    )
                )
                AST,
        ];

        yield 'with attributes' => [
            [
                'file' => __DIR__ . '/EchoGreeter.php',
                '--configuration' => __DIR__ . '/infection.json5',
                '--show-attributes' => null,
            ],
            <<<'AST'
                array(
                    0: Stmt_Declare(
                        declares: array(
                            0: DeclareItem(
                                key: Identifier(
                                    eligible: false
                                    nodeId: 2
                                    origNode: nodeId(2)
                                    parent: nodeId(1)
                                )
                                value: Scalar_Int(
                                    eligible: false
                                    kind: KIND_DEC (10)
                                    nodeId: 3
                                    origNode: nodeId(3)
                                    parent: nodeId(1)
                                    rawValue: 1
                                )
                                eligible: false
                                nodeId: 1
                                origNode: nodeId(1)
                                parent: nodeId(0)
                            )
                        )
                        eligible: false
                        next: nodeId(4)
                        nodeId: 0
                        origNode: nodeId(0)
                    )
                    1: Stmt_Namespace(
                        name: Name(
                            eligible: false
                            nodeId: 5
                            origNode: nodeId(5)
                            parent: nodeId(4)
                        )
                        stmts: array(
                            0: Stmt_Class(
                                name: Identifier(
                                    eligible: false
                                    nodeId: 7
                                    origNode: nodeId(7)
                                    parent: nodeId(6)
                                )
                                implements: array(
                                    0: Name(
                                        eligible: false
                                        nodeId: 8
                                        origNode: nodeId(8)
                                        parent: nodeId(6)
                                        resolvedName: FullyQualified(Infection\Tests\Command\Debug\DumpAstCommand\Greeter)
                                    )
                                )
                                stmts: array(
                                    0: Stmt_ClassMethod(
                                        name: Identifier(
                                            eligible: true
                                            functionName: greet
                                            functionScope: nodeId(9)
                                            isInsideFunction: true
                                            isStrictTypes: true
                                            nodeId: 10
                                            origNode: nodeId(10)
                                            parent: nodeId(9)
                                            reflectionClass: Infection\Reflection\CoreClassReflection
                                            tests: Closure
                                        )
                                        returnType: Identifier(
                                            eligible: true
                                            functionName: greet
                                            functionScope: nodeId(9)
                                            isInsideFunction: true
                                            isStrictTypes: true
                                            nodeId: 11
                                            origNode: nodeId(11)
                                            parent: nodeId(9)
                                            reflectionClass: Infection\Reflection\CoreClassReflection
                                            tests: Closure
                                        )
                                        stmts: array(
                                            0: Stmt_Echo(
                                                exprs: array(
                                                    0: Scalar_String(
                                                        eligible: true
                                                        functionName: greet
                                                        functionScope: nodeId(9)
                                                        isInsideFunction: true
                                                        isStrictTypes: true
                                                        kind: KIND_SINGLE_QUOTED (1)
                                                        nodeId: 13
                                                        origNode: nodeId(13)
                                                        parent: nodeId(12)
                                                        rawValue: 'Hello world!'
                                                        reflectionClass: Infection\Reflection\CoreClassReflection
                                                        tests: Closure
                                                    )
                                                )
                                                eligible: true
                                                functionName: greet
                                                functionScope: nodeId(9)
                                                isInsideFunction: true
                                                isStrictTypes: true
                                                nodeId: 12
                                                origNode: nodeId(12)
                                                parent: nodeId(9)
                                                reflectionClass: Infection\Reflection\CoreClassReflection
                                                tests: Closure
                                            )
                                        )
                                        eligible: true
                                        functionName: greet
                                        isOnFunctionSignature: true
                                        isStrictTypes: true
                                        nodeId: 9
                                        origNode: nodeId(9)
                                        parent: nodeId(6)
                                        reflectionClass: Infection\Reflection\CoreClassReflection
                                        tests: Closure
                                    )
                                )
                                eligible: false
                                nodeId: 6
                                origNode: nodeId(6)
                                parent: nodeId(4)
                            )
                        )
                        eligible: false
                        kind: 1
                        next: nodeId(6)
                        nodeId: 4
                        origNode: nodeId(4)
                    )
                )
                AST,
        ];

        yield 'with explicit no changed lines' => [
            [
                'file' => __DIR__ . '/EchoGreeter.php',
                '--configuration' => __DIR__ . '/infection.json5',
                '--changed-lines-ranges' => null,
            ],
            <<<'AST'
                array(
                    0: Stmt_Declare(
                        declares: array(
                            0: DeclareItem(
                                key: Identifier(
                                    eligible: false
                                    endLine: 34
                                    nodeId: 2
                                    origNode: nodeId(2)
                                    parent: nodeId(1)
                                    startLine: 34
                                )
                                value: Scalar_Int(
                                    eligible: false
                                    endLine: 34
                                    kind: KIND_DEC (10)
                                    nodeId: 3
                                    origNode: nodeId(3)
                                    parent: nodeId(1)
                                    rawValue: 1
                                    startLine: 34
                                )
                                eligible: false
                                endLine: 34
                                nodeId: 1
                                origNode: nodeId(1)
                                parent: nodeId(0)
                                startLine: 34
                            )
                        )
                        eligible: false
                        endLine: 34
                        next: nodeId(4)
                        nodeId: 0
                        origNode: nodeId(0)
                        startLine: 34
                    )
                    1: Stmt_Namespace(
                        name: Name(
                            eligible: false
                            endLine: 36
                            nodeId: 5
                            origNode: nodeId(5)
                            parent: nodeId(4)
                            startLine: 36
                        )
                        stmts: array(
                            0: Stmt_Class(
                                name: Identifier(
                                    eligible: false
                                    endLine: 38
                                    nodeId: 7
                                    origNode: nodeId(7)
                                    parent: nodeId(6)
                                    startLine: 38
                                )
                                implements: array(
                                    0: Name(
                                        eligible: false
                                        endLine: 38
                                        nodeId: 8
                                        origNode: nodeId(8)
                                        parent: nodeId(6)
                                        resolvedName: FullyQualified(Infection\Tests\Command\Debug\DumpAstCommand\Greeter)
                                        startLine: 38
                                    )
                                )
                                stmts: array(
                                    0: Stmt_ClassMethod(
                                        name: Identifier(
                                            eligible: false
                                            endLine: 40
                                            functionName: greet
                                            functionScope: nodeId(9)
                                            isInsideFunction: true
                                            isStrictTypes: true
                                            nodeId: 10
                                            origNode: nodeId(10)
                                            parent: nodeId(9)
                                            reflectionClass: Infection\Reflection\CoreClassReflection
                                            startLine: 40
                                        )
                                        returnType: Identifier(
                                            eligible: false
                                            endLine: 40
                                            functionName: greet
                                            functionScope: nodeId(9)
                                            isInsideFunction: true
                                            isStrictTypes: true
                                            nodeId: 11
                                            origNode: nodeId(11)
                                            parent: nodeId(9)
                                            reflectionClass: Infection\Reflection\CoreClassReflection
                                            startLine: 40
                                        )
                                        stmts: array(
                                            0: Stmt_Echo(
                                                exprs: array(
                                                    0: Scalar_String(
                                                        eligible: false
                                                        endLine: 42
                                                        functionName: greet
                                                        functionScope: nodeId(9)
                                                        isInsideFunction: true
                                                        isStrictTypes: true
                                                        kind: KIND_SINGLE_QUOTED (1)
                                                        nodeId: 13
                                                        origNode: nodeId(13)
                                                        parent: nodeId(12)
                                                        rawValue: 'Hello world!'
                                                        reflectionClass: Infection\Reflection\CoreClassReflection
                                                        startLine: 42
                                                    )
                                                )
                                                eligible: false
                                                endLine: 42
                                                functionName: greet
                                                functionScope: nodeId(9)
                                                isInsideFunction: true
                                                isStrictTypes: true
                                                nodeId: 12
                                                origNode: nodeId(12)
                                                parent: nodeId(9)
                                                reflectionClass: Infection\Reflection\CoreClassReflection
                                                startLine: 42
                                            )
                                        )
                                        eligible: false
                                        endLine: 43
                                        functionName: greet
                                        isOnFunctionSignature: true
                                        isStrictTypes: true
                                        nodeId: 9
                                        origNode: nodeId(9)
                                        parent: nodeId(6)
                                        reflectionClass: Infection\Reflection\CoreClassReflection
                                        startLine: 40
                                    )
                                )
                                eligible: false
                                endLine: 44
                                nodeId: 6
                                origNode: nodeId(6)
                                parent: nodeId(4)
                                startLine: 38
                            )
                        )
                        eligible: false
                        endLine: 44
                        kind: 1
                        next: nodeId(6)
                        nodeId: 4
                        origNode: nodeId(4)
                        startLine: 36
                    )
                )
                AST,
        ];

        $fullyEligibleScenario = [
            'command' => [
                'file' => __DIR__ . '/EchoGreeter.php',
                '--configuration' => __DIR__ . '/infection.json5',
                '--changed-lines-ranges' => '42:42,40:42',
            ],
            'expected' => <<<'AST'
                array(
                    0: Stmt_Declare(
                        declares: array(
                            0: DeclareItem(
                                key: Identifier(
                                    eligible: false
                                    endLine: 34
                                    nodeId: 2
                                    origNode: nodeId(2)
                                    parent: nodeId(1)
                                    startLine: 34
                                )
                                value: Scalar_Int(
                                    eligible: false
                                    endLine: 34
                                    kind: KIND_DEC (10)
                                    nodeId: 3
                                    origNode: nodeId(3)
                                    parent: nodeId(1)
                                    rawValue: 1
                                    startLine: 34
                                )
                                eligible: false
                                endLine: 34
                                nodeId: 1
                                origNode: nodeId(1)
                                parent: nodeId(0)
                                startLine: 34
                            )
                        )
                        eligible: false
                        endLine: 34
                        next: nodeId(4)
                        nodeId: 0
                        origNode: nodeId(0)
                        startLine: 34
                    )
                    1: Stmt_Namespace(
                        name: Name(
                            eligible: false
                            endLine: 36
                            nodeId: 5
                            origNode: nodeId(5)
                            parent: nodeId(4)
                            startLine: 36
                        )
                        stmts: array(
                            0: Stmt_Class(
                                name: Identifier(
                                    eligible: false
                                    endLine: 38
                                    nodeId: 7
                                    origNode: nodeId(7)
                                    parent: nodeId(6)
                                    startLine: 38
                                )
                                implements: array(
                                    0: Name(
                                        eligible: false
                                        endLine: 38
                                        nodeId: 8
                                        origNode: nodeId(8)
                                        parent: nodeId(6)
                                        resolvedName: FullyQualified(Infection\Tests\Command\Debug\DumpAstCommand\Greeter)
                                        startLine: 38
                                    )
                                )
                                stmts: array(
                                    0: Stmt_ClassMethod(
                                        name: Identifier(
                                            eligible: true
                                            endLine: 40
                                            functionName: greet
                                            functionScope: nodeId(9)
                                            isInsideFunction: true
                                            isStrictTypes: true
                                            nodeId: 10
                                            origNode: nodeId(10)
                                            parent: nodeId(9)
                                            reflectionClass: Infection\Reflection\CoreClassReflection
                                            startLine: 40
                                            tests: Closure
                                        )
                                        returnType: Identifier(
                                            eligible: true
                                            endLine: 40
                                            functionName: greet
                                            functionScope: nodeId(9)
                                            isInsideFunction: true
                                            isStrictTypes: true
                                            nodeId: 11
                                            origNode: nodeId(11)
                                            parent: nodeId(9)
                                            reflectionClass: Infection\Reflection\CoreClassReflection
                                            startLine: 40
                                            tests: Closure
                                        )
                                        stmts: array(
                                            0: Stmt_Echo(
                                                exprs: array(
                                                    0: Scalar_String(
                                                        eligible: true
                                                        endLine: 42
                                                        functionName: greet
                                                        functionScope: nodeId(9)
                                                        isInsideFunction: true
                                                        isStrictTypes: true
                                                        kind: KIND_SINGLE_QUOTED (1)
                                                        nodeId: 13
                                                        origNode: nodeId(13)
                                                        parent: nodeId(12)
                                                        rawValue: 'Hello world!'
                                                        reflectionClass: Infection\Reflection\CoreClassReflection
                                                        startLine: 42
                                                        tests: Closure
                                                    )
                                                )
                                                eligible: true
                                                endLine: 42
                                                functionName: greet
                                                functionScope: nodeId(9)
                                                isInsideFunction: true
                                                isStrictTypes: true
                                                nodeId: 12
                                                origNode: nodeId(12)
                                                parent: nodeId(9)
                                                reflectionClass: Infection\Reflection\CoreClassReflection
                                                startLine: 42
                                                tests: Closure
                                            )
                                        )
                                        eligible: true
                                        endLine: 43
                                        functionName: greet
                                        isOnFunctionSignature: true
                                        isStrictTypes: true
                                        nodeId: 9
                                        origNode: nodeId(9)
                                        parent: nodeId(6)
                                        reflectionClass: Infection\Reflection\CoreClassReflection
                                        startLine: 40
                                        tests: Closure
                                    )
                                )
                                eligible: false
                                endLine: 44
                                nodeId: 6
                                origNode: nodeId(6)
                                parent: nodeId(4)
                                startLine: 38
                            )
                        )
                        eligible: false
                        endLine: 44
                        kind: 1
                        next: nodeId(6)
                        nodeId: 4
                        origNode: nodeId(4)
                        startLine: 36
                    )
                )
                AST,
        ];

        yield 'with explicit a changed line touching a mutation candidate' => $fullyEligibleScenario;

        yield 'with multiple source symbol selectors' => [
            [
                'file' => __DIR__ . '/EchoGreeter.php',
                '--configuration' => __DIR__ . '/infection.json5',
                'paths' => [
                    'OtherClass::method',
                    'EchoGreeter::greet',
                ],
            ],
            $fullyEligibleScenario['expected'],
        ];

        yield 'with a source symbol selector and another source file' => [
            [
                'file' => __DIR__ . '/EchoGreeter.php',
                '--configuration' => __DIR__ . '/infection.json5',
                'paths' => [
                    'EchoGreeter::greet',
                    __DIR__ . '/Greeter.php',
                ],
            ],
            $fullyEligibleScenario['expected'],
        ];

        yield 'with a source symbol selector and a test file' => [
            [
                'file' => __DIR__ . '/EchoGreeter.php',
                '--configuration' => __DIR__ . '/infection.json5',
                'paths' => [
                    'EchoGreeter::greet',
                    __DIR__ . '/../../Option/PathsArgumentTest.php',
                ],
            ],
            $fullyEligibleScenario['expected'],
            <<<'STDERR'
                [warning] Test paths and test framework options are ignored by debug:dump-ast because it does not run tests.

                STDERR,
        ];
    }

    /**
     * @param array<string, string|list<string>|null> $options
     */
    #[DataProvider('invalidFileProvider')]
    public function test_it_rejects_invalid_files(
        string $file,
        string $expectedMessage,
        array $options = [],
    ): void {
        $tester = $this->createCommandTester();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $tester->execute([
            'file' => $file,
            ...$options,
        ]);
    }

    public static function invalidFileProvider(): iterable
    {
        yield 'blank value' => [
            'file' => ' ',
            'expectedMessage' => 'Expected the argument "file" to be a file path. Got "".',
        ];

        yield 'non-existent file' => [
            'file' => 'non-existent-file',
            'expectedMessage' => 'Expected "non-existent-file" to be a readable file path.',
        ];

        yield 'non-existent file with a percent sign (sprintf message corruption)' => [
            'file' => '80%.php',
            'expectedMessage' => 'Expected "80%.php" to be a readable file path.',
        ];

        yield 'non-existent file with a conversion specification (sprintf message corruption)' => [
            'file' => '80%s.php',
            'expectedMessage' => 'Expected "80%s.php" to be a readable file path.',
        ];

        yield 'non-existent file with an escaped percent sign (sprintf message corruption)' => [
            'file' => '80%%.php',
            'expectedMessage' => 'Expected "80%%.php" to be a readable file path.',
        ];

        yield 'non-existent positional path' => [
            'file' => __DIR__ . '/EchoGreeter.php',
            'expectedMessage' => 'Invalid positional argument "./Missing.php": expected a readable file or directory, a source path filter or a source symbol selector.',
            'options' => [
                '--configuration' => __DIR__ . '/infection.json5',
                'paths' => [
                    'EchoGreeter::greet',
                    './Missing.php',
                ],
            ],
        ];

        yield 'invalid changed-lines-ranges format (invalid count)' => [
            'file' => __DIR__ . '/EchoGreeter.php',
            'expectedMessage' => 'Expected a range to follow the pattern "<startLineNumber>:<endLineNumber>". Got "invalid".',
            'options' => [
                '--configuration' => __DIR__ . '/infection.json5',
                '--changed-lines-ranges' => 'invalid',
            ],
        ];

        yield 'invalid changed-lines-ranges format (not integerish)' => [
            'file' => __DIR__ . '/EchoGreeter.php',
            'expectedMessage' => 'Invalid line numbers. Failed for the range "12:3.2".',
            'options' => [
                '--configuration' => __DIR__ . '/infection.json5',
                '--changed-lines-ranges' => '12:3.2',
            ],
        ];

        yield 'invalid changed-lines-ranges format (invalid count) with a percent sign (sprintf message corruption)' => [
            'file' => __DIR__ . '/EchoGreeter.php',
            'expectedMessage' => 'Expected a range to follow the pattern "<startLineNumber>:<endLineNumber>". Got "80%".',
            'options' => [
                '--configuration' => __DIR__ . '/infection.json5',
                '--changed-lines-ranges' => '80%',
            ],
        ];

        yield 'invalid changed-lines-ranges format (invalid count) with a conversion specification (sprintf message corruption)' => [
            'file' => __DIR__ . '/EchoGreeter.php',
            'expectedMessage' => 'Expected a range to follow the pattern "<startLineNumber>:<endLineNumber>". Got "80%s".',
            'options' => [
                '--configuration' => __DIR__ . '/infection.json5',
                '--changed-lines-ranges' => '80%s',
            ],
        ];

        yield 'invalid changed-lines-ranges format (invalid count) with an escaped percent sign (sprintf message corruption)' => [
            'file' => __DIR__ . '/EchoGreeter.php',
            'expectedMessage' => 'Expected a range to follow the pattern "<startLineNumber>:<endLineNumber>". Got "80%%".',
            'options' => [
                '--configuration' => __DIR__ . '/infection.json5',
                '--changed-lines-ranges' => '80%%',
            ],
        ];

        yield 'invalid changed-lines-ranges format (not integerish) with a percent sign (sprintf message corruption)' => [
            'file' => __DIR__ . '/EchoGreeter.php',
            'expectedMessage' => 'Invalid line numbers. Failed for the range "12:80%".',
            'options' => [
                '--configuration' => __DIR__ . '/infection.json5',
                '--changed-lines-ranges' => '12:80%',
            ],
        ];

        yield 'invalid changed-lines-ranges format (not integerish) with a conversion specification (sprintf message corruption)' => [
            'file' => __DIR__ . '/EchoGreeter.php',
            'expectedMessage' => 'Invalid line numbers. Failed for the range "12:80%s".',
            'options' => [
                '--configuration' => __DIR__ . '/infection.json5',
                '--changed-lines-ranges' => '12:80%s',
            ],
        ];

        yield 'invalid changed-lines-ranges format (not integerish) with an escaped percent sign (sprintf message corruption)' => [
            'file' => __DIR__ . '/EchoGreeter.php',
            'expectedMessage' => 'Invalid line numbers. Failed for the range "12:80%%".',
            'options' => [
                '--configuration' => __DIR__ . '/infection.json5',
                '--changed-lines-ranges' => '12:80%%',
            ],
        ];
    }

    private function createCommandTester(): CommandTester
    {
        $container = Container::create();

        $application = new Application($container);

        $command = new DumpAstCommand(
            $container->getFileSystem(),
        );
        $command->setApplication($application);

        return new CommandTester($command);
    }
}
