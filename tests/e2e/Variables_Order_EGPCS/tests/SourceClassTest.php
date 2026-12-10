<?php

declare(strict_types=1);

namespace Variables_Order_EGPCS\Test;

use Variables_Order_EGPCS\SourceClass;
use PHPUnit\Framework\TestCase;

final class SourceClassTest extends TestCase
{
    public function test_hello(): void
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
