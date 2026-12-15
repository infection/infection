<?php

declare(strict_types=1);

namespace Method_Attribute_Signature\Test;

use Method_Attribute_Signature\SourceClass;
use PHPUnit\Framework\TestCase;

final class SourceClassTest extends TestCase
{
    public function test_without_attribute(): void
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->withoutAttribute());
    }

    public function test_with_attribute_on_its_own_line(): void
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->withAttributeOnItsOwnLine());
    }

    public function test_with_attribute_on_the_same_line(): void
    {
        $sourceClass = new SourceClass();
        $this->assertSame('hello', $sourceClass->withAttributeOnTheSameLine());
    }
}
