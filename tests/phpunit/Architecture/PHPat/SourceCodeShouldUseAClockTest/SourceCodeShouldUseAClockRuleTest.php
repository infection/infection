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

namespace Infection\Tests\Architecture\PHPat\SourceCodeShouldUseAClockTest;

use function array_map;
use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use Infection\Engine;
use Infection\Tests\Architecture\PHPat\SourceCodeShouldUseAClockTest;
use Override;
use PHPat\Rule\Assertion\Relation\Construct\NewRule;
use PhpParser\Node;
use PHPStan\Analyser\ScopeContext;
use PHPStan\Analyser\ScopeFactory;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Testing\PHPStanTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use function sprintf;

#[CoversClass(SourceCodeShouldUseAClockTest::class)]
final class SourceCodeShouldUseAClockRuleTest extends PHPStanTestCase
{
    /**
     * @param class-string $source
     * @param class-string $constructedClass
     * @param list<string> $expected
     */
    #[DataProvider('constructionProvider')]
    public function test_it_checks_date_time_construction(
        string $source,
        string $constructedClass,
        array $expected,
    ): void {
        $container = self::getContainer();
        $rule = $container->getByType(NewRule::class);
        $scopeFactory = $container->getByType(ScopeFactory::class);
        $class = self::createReflectionProvider()->getClass($source);
        $file = $class->getFileName();
        $this->assertNotNull($file);

        $scope = $scopeFactory
            ->create(ScopeContext::create($file))
            ->enterClass($class)
        ;

        $errors = $rule->processNode(
            new Node\Expr\New_(new Node\Name\FullyQualified($constructedClass)),
            $scope,
        );

        $actual = array_map(
            static fn (IdentifierRuleError $error): string => $error->getMessage(),
            $errors,
        );

        $this->assertSame($expected, $actual);
    }

    public static function constructionProvider(): iterable
    {
        yield 'mutable date-time in source code' => [
            Engine::class,
            DateTime::class,
            [sprintf('%s should not construct DateTime', Engine::class)],
        ];

        yield 'immutable date-time in source code' => [
            Engine::class,
            DateTimeImmutable::class,
            [sprintf('%s should not construct DateTimeImmutable', Engine::class)],
        ];

        yield 'time zone in source code' => [
            Engine::class,
            DateTimeZone::class,
            [],
        ];

        yield 'date-time in test code' => [
            self::class,
            DateTimeImmutable::class,
            [],
        ];
    }

    #[Override]
    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/Fixtures/clock-rule.neon'];
    }
}
