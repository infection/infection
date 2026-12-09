<?php

declare(strict_types=1);

namespace PCOVDirectoryWithSpaces\Tests;

use PCOVDirectoryWithSpaces\SourceClass;
use PHPUnit\Framework\TestCase;

class SourceClassTest extends TestCase
{
    public function test_hello()
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
