<?php

declare(strict_types=1);

namespace PhpUnitCustomConfigDir\Test;

use PhpUnitCustomConfigDir\SourceClass;
use PHPUnit\Framework\TestCase;

class SourceClassTest extends TestCase
{
    public function test_hello()
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
