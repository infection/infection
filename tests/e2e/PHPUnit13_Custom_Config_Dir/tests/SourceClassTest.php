<?php

declare(strict_types=1);

namespace PHPUnit13CustomConfigDir\Test;

use PHPUnit13CustomConfigDir\SourceClass;
use PHPUnit\Framework\TestCase;

final class SourceClassTest extends TestCase
{
    public function test_hello(): void
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
