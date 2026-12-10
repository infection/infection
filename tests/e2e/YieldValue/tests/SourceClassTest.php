<?php

declare(strict_types=1);

namespace YieldValue\Test;

use YieldValue\SourceClass;
use PHPUnit\Framework\TestCase;

final class SourceClassTest extends TestCase
{
    public function test_hello(): void
    {
        $sourceClass = new SourceClass();
        $result = $sourceClass->hello();

        foreach ($result as $key => $value) {
            self::assertSame('key', $key);
            self::assertSame('value', $value);
        }
    }
}
