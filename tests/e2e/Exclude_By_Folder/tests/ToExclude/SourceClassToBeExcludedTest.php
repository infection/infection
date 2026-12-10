<?php

declare(strict_types=1);

namespace Exclude_By_Folder\Test;

use Exclude_By_Folder\ToExclude\SourceClassToBeExcluded;
use PHPUnit\Framework\TestCase;

final class SourceClassToBeExcludedTest extends TestCase
{
    public function test_hello(): void
    {
        $sourceClass = new SourceClassToBeExcluded();
        $this->assertSame('hello', $sourceClass->hello());
    }
}
