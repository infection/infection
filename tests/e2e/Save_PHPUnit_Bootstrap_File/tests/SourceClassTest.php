<?php

declare(strict_types=1);

namespace SavePhpUnitBoostrapFile\Test;

use PHPUnit\Framework\TestCase;
use SavePhpUnitBoostrapFile\CustomAutoloadedClass;

final class SourceClassTest extends TestCase
{
    public function test_hello(): void
    {
        $sourceClass = new CustomAutoloadedClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
