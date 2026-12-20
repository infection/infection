<?php

declare(strict_types=1);

namespace Composer_Xdebug_Handler_Version_1\Test;

use Composer_Xdebug_Handler_Version_1\SourceClass;
use PHPUnit\Framework\TestCase;

final class SourceClassTest extends TestCase
{
    public function test_hello(): void
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
