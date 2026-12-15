<?php

declare(strict_types=1);

namespace Github1735\Test;

use Github1735\SourceClass;
use PHPUnit\Framework\TestCase;

final class SourceClassTest extends TestCase
{
    public function test_hello(): void
    {
        $sourceClass = new SourceClass();
        self::assertTrue($sourceClass->hello()['class']->foo());
    }
}
