<?php

class SourceClass
{
    public function add(int $a, int $b): int
    {
        return $a + $b;
    }
}

// The issue reported by PHPStan for this function is in the baseline,
// so it must not kill mutants of this file.
function foo(mixed $value): string
{
    return $value;
}
