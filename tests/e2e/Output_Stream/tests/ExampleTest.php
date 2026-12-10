<?php

declare(strict_types=1);

namespace OutputStream;

use PHPUnit\Framework\TestCase;

final class ExampleTest extends TestCase
{
    public function test1(): void
    {
        $example = new Example();
        $result = $example->run();
        $this->assertTrue($result);
    }
}
