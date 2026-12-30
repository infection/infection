<?php

declare(strict_types=1);

namespace Psalm_Integration;

// No test runs this class. Only Psalm finds, through its reference index, that the call is not valid
// any more when a mutant makes the method protected.
final class SecondSourceClass
{
    /**
     * @return non-empty-array<int, string>
     */
    public function callSourceClass(SourceClass $sourceClass): array
    {
        return $sourceClass->returnNonEmptyArray();
    }
}
