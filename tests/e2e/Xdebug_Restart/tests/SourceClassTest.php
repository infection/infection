<?php

namespace XdebugRestart\Test;

use PHPUnit\Framework\TestCase;
use XdebugRestart\SourceClass;

class SourceClassTest extends TestCase
{
    public function test_hello()
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
