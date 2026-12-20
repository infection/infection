<?php

declare(strict_types=1);

use Initial_Configuration\SourceClass;
use PHPUnit\Framework\TestCase;

final class Initial_Configuration_Test extends TestCase
{
    public function test_hello(): void
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
