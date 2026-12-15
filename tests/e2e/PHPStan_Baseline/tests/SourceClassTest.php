<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class SourceClassTest extends TestCase
{
    public function test_add(): void
    {
        $sourceClass = new SourceClass();

        // Weak on purpose: the Plus mutant must escape the tests and reach PHPStan
        $this->assertIsInt($sourceClass->add(1, 2));
    }
}
