<?php

declare(strict_types=1);

namespace PCOVDirectoryWithSpaces\Tests;

use PCOVDirectoryWithSpaces\SourceClass;
use PHPUnit\Framework\TestCase;

final class SourceClassTest extends TestCase
{
    public function test_hello(): void
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
