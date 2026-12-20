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

namespace Infection\Tests\Mutator\Util;

use Infection\Mutator\Util\NameResolver;
use Infection\PhpParser\Visitor\ReflectionVisitor;
use Infection\Reflection\CoreClassReflection;
use Infection\Reflection\NullReflection;
use PhpParser\Node;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(NameResolver::class)]
final class NameResolverTest extends TestCase
{
    public function test_it_resolves_self_name_to_fully_qualified_name(): void
    {
        $name = new Node\Name('self');
        $name->setAttribute(
            ReflectionVisitor::REFLECTION_CLASS_KEY,
            CoreClassReflection::fromClassName(self::class),
        );

        $resolvedName = NameResolver::resolveName($name);

        $this->assertInstanceOf(Node\Name\FullyQualified::class, $resolvedName);
        $this->assertSame(self::class, $resolvedName->toString());
    }

    public function test_it_does_not_resolve_self_in_an_anonymous_class(): void
    {
        $name = new Node\Name('self', [ReflectionVisitor::REFLECTION_CLASS_KEY => new NullReflection()]);

        $this->assertSame($name, NameResolver::resolveName($name));
    }

    #[DataProvider('lateBoundNameProvider')]
    public function test_it_does_not_resolve_static_and_parent(string $value): void
    {
        $name = new Node\Name($value);
        $name->setAttribute('resolvedName', $name);

        $this->assertSame($name, NameResolver::resolveName($name));
    }

    public static function lateBoundNameProvider(): iterable
    {
        yield 'static' => ['static'];

        yield 'parent' => ['parent'];
    }
}
