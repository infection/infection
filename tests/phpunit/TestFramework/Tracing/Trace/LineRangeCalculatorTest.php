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

namespace Infection\Tests\TestFramework\Tracing\Trace;

use Infection\PhpParser\Visitor\ReflectionVisitor;
use Infection\TestFramework\Tracing\Trace\LineRangeCalculator;
use Infection\Testing\SingletonContainer;
use Override;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitor\ParentConnectingVisitor;
use PhpParser\NodeVisitorAbstract;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function range;

#[CoversClass(LineRangeCalculator::class)]
final class LineRangeCalculatorTest extends TestCase
{
    /**
     * @param int[] $nodeRange
     */
    #[DataProvider('provideCodeAndRangeCases')]
    public function test_it_can_find_the_outer_most_array(string $code, array $nodeRange): void
    {
        $nodes = SingletonContainer::getContainer()->getParser()->parse($code);

        $spy = $this->createSpyTraverser();

        $traverser = new NodeTraverser();
        $traverser->addVisitor(new ParentConnectingVisitor());
        $traverser->addVisitor($spy);
        $traverser->traverse($nodes);

        // TODO: fix this; it is out of the contract of NodeVisitor...
        $range = $spy->range;

        $this->assertSame($nodeRange, $range);
    }

    public static function provideCodeAndRangeCases(): iterable
    {
        /* @see https://github.com/infection/infection/issues/815 */
        yield 'Code from original issue 815' => [
            <<<'PHP'
                <?php

                function getConfig(): array
                {
                    return [// line 5 of code snippet
                        'cors' => [
                            'allow-origin' => [],
                            'allow-methods' => ['DELETE', 'GET', 'POST', 'PUT'],
                            'allow-headers' => [
                                'Accept',
                                'Content-Type',
                            ],
                            'allow-credentials' => false,
                            'expose-headers' => [],
                            'max-age' => $findMe,
                        ],
                        'debug' => false,
                        'doctrine.dbal.db.options' => [
                            'configuration' => [
                                'cache.result' => ['type' => 'apcu'],
                            ],
                            'connection' => [
                                'driver' => 'pdo_pgsql',
                                'charset' => 'utf8',
                                'user' => getenv('DATABASE_USER'),
                                'password' => getenv('DATABASE_PASS'),
                                'host' => getenv('DATABASE_HOST'),
                                'port' => getenv('DATABASE_PORT'),
                                'dbname' => getenv('DATABASE_NAME'),
                            ],
                        ],
                        'doctrine.orm.em.options' => [
                            'cache.hydration' => ['type' => 'apcu'],
                            'cache.metadata' => ['type' => 'apcu'],
                            'cache.query' => ['type' => 'apcu'],
                            'proxies.dir' => $cacheDir.'/doctrine/proxies',
                        ],
                        'monolog' => [
                            'name' => 'petstore',
                            'path' => $logDir.'/application.log',
                            'level' => Logger::NOTICE,
                        ],
                        'routerCacheFile' => $cacheDir.'/routes.php',
                    ]; // line 44 of code snippet
                }


                PHP,
            range(5, 44),
        ];

        yield 'code outside of array' => [
            <<<'PHP'
                <?php

                function foo(): void
                {
                    (static function() {
                        $a = $findMe;
                    })();
                }
                PHP,
            [6],
        ];

        yield 'function signature' => [
            <<<'PHP'
                <?php

                class Test {
                    public function findMe() // line 4
                    {
                        // ...
                    }
                }
                PHP,
            [4],
        ];

        yield 'function signature with an attribute on its own line' => [
            <<<'PHP'
                <?php

                class Test {
                    #[Route]
                    public function findMe() // line 5
                    {
                        // ...
                    }
                }
                PHP,
            [5],
        ];

        yield 'function signature with several attribute lines' => [
            <<<'PHP'
                <?php

                class Test {
                    #[Route(
                        path: '/',
                        methods: ['GET'],
                    )]
                    #[IsGranted('ROLE_USER')]
                    public function findMe() // line 9
                    {
                        // ...
                    }
                }
                PHP,
            [9],
        ];

        yield 'function signature with an attribute on the same line' => [
            <<<'PHP'
                <?php

                class Test {
                    #[Route] public function findMe() // line 4
                    {
                        // ...
                    }
                }
                PHP,
            [4],
        ];

        yield 'function signature with the name on its own line' => [
            <<<'PHP'
                <?php

                class Test {
                    #[Route]
                    public function
                    findMe() // line 6
                    {
                        // ...
                    }
                }
                PHP,
            [6],
        ];
    }

    private function createSpyTraverser(): NodeVisitor
    {
        return new class extends NodeVisitorAbstract {
            /**
             * @var int[]
             */
            public array $range = [];

            #[Override]
            public function leaveNode(Node $node)
            {
                if ($node instanceof Node\Stmt\ClassMethod && $node->name->name === 'findMe') {
                    $node->setAttribute(ReflectionVisitor::IS_ON_FUNCTION_SIGNATURE, true);

                    $lineRange = new LineRangeCalculator();
                    $this->range = $lineRange->calculateRange($node)->range;
                }

                if ($node instanceof Node\Expr\Variable && $node->name === 'findMe') {
                    $lineRange = new LineRangeCalculator();
                    $this->range = $lineRange->calculateRange($node)->range;
                }

                return null;
            }
        };
    }
}
