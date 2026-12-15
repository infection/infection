<?php

declare(strict_types=1);

namespace Ignore_All_Mutations\Test;

use Ignore_All_Mutations\SourceClass;
use PHPUnit\Framework\TestCase;

final class SourceClassTest extends TestCase
{
    public function test_hello(): void
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello(100));
        $this->assertSame('bye', $sourceClass->hello(-100));
    }

    public function test_add(): void
    {
        $sourceClass = new SourceClass();
        $this->assertSame(4, $sourceClass->add(2, 2));
    }

}
