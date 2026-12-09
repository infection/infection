<?php

declare(strict_types=1);

namespace PSR_0_Autoloader\Test;

use PSR_0_Autoloader\SourceClass;
use PHPUnit\Framework\TestCase;

class SourceClassTest extends TestCase
{
    public function test_hello()
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
