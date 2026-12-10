<?php

declare(strict_types=1);

namespace NamespaceIgnore_\Test;

use NamespaceIgnore_\SourceClass;
use PHPUnit\Framework\TestCase;

final class SourceClassTest extends TestCase
{
    public function test_hello(): void
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
