<?php

declare(strict_types=1);

namespace MemoryLimit\Test;

use MemoryLimit\SourceClass;
use PHPUnit\Framework\TestCase;

final class SourceClassTest extends TestCase
{
    public function test_count(): void
    {
        $sourceClass = new SourceClass();
        $this->assertSame(1, $sourceClass->count());
    }
}
