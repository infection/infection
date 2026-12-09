<?php

declare(strict_types=1);

namespace Without_Git\Test;

use Without_Git\SourceClass;
use PHPUnit\Framework\TestCase;

final class SourceClassTest extends TestCase
{
    public function test_hello()
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
