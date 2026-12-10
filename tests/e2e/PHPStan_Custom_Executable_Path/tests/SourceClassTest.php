<?php

declare(strict_types=1);

namespace PHPStan_Custom_Executable_Path\Test;

use PHPStan_Custom_Executable_Path\SourceClass;
use PHPUnit\Framework\TestCase;

final class SourceClassTest extends TestCase
{
    public function test_hello(): void
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
