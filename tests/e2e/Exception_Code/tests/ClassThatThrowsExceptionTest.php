<?php

declare(strict_types=1);

namespace ExceptionCode\Test;

use ExceptionCode\ClassThatThrowsException;
use PHPUnit\Framework\TestCase;

final class ClassThatThrowsExceptionTest extends TestCase
{
    public function test_exception_code_is_correct(): void
    {
        $this->expectExceptionMessage('some message');
        $this->expectExceptionCode(1337);

        ClassThatThrowsException::someMethod();
    }
}
