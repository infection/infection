<?php

declare(strict_types=1);

namespace PHPUnit_XSD_Validation\Test;

use PHPUnit_XSD_Validation\SourceClass;
use PHPUnit\Framework\TestCase;

final class SourceClassTest extends TestCase
{
    public function test_hello(): void
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
