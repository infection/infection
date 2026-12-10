<?php

declare(strict_types=1);

namespace Exclude_by_file_name\Test;

use Exclude_by_file_name\SourceClass;
use PHPUnit\Framework\TestCase;

final class SourceClassTest extends TestCase
{
    public function test_hello(): void
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
