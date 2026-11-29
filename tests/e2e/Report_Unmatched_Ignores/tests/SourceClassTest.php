<?php

declare(strict_types=1);

namespace Report_Unmatched_Ignores\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Report_Unmatched_Ignores\SourceClass;

#[CoversClass(SourceClass::class)]
final class SourceClassTest extends TestCase
{
    public function test_it_returns_the_values(): void
    {
        $sourceClass = new SourceClass();

        $this->assertTrue($sourceClass->ignoredByConfig());
        $this->assertFalse($sourceClass->partlyUsedAnnotation());
        $this->assertSame('value', $sourceClass->nothingToMutate());
        $this->assertSame([false, true], $sourceClass->notIgnored());
    }
}
