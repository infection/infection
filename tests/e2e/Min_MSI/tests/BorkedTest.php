<?php

declare(strict_types=1);

namespace Min_MSI\Test;

use Min_MSI\UntestedClass;
use PHPUnit\Framework\TestCase;

final class BorkedTest extends TestCase
{
    public function test_hello(): void
    {
        $sourceClass = new UntestedClass();
        $sourceClass->hello();

        $this->assertTrue(true);
    }
}
