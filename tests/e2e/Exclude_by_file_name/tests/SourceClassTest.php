<?php

declare(strict_types=1);

namespace Exclude_by_file_name\Test;

use Exclude_by_file_name\SourceClass;
use PHPUnit\Framework\TestCase;

class SourceClassTest extends TestCase
{
    public function test_hello()
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
