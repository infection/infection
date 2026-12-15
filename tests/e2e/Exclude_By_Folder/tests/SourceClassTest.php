<?php

declare(strict_types=1);

namespace Exclude_By_Folder\Test;

use Exclude_By_Folder\SourceClass;
use PHPUnit\Framework\TestCase;

final class SourceClassTest extends TestCase
{
    public function test_hello(): void
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
