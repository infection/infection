<?php

declare(strict_types=1);

namespace Report_Unmatched_Ignores;

final class SourceClass
{
    public function ignoredByConfig(): bool
    {
        return true;
    }

    // @infection-ignore FalseValue, TrueValue
    public function partlyUsedAnnotation(): bool
    {
        return false;
    }

    // @infection-ignore-all
    public function nothingToMutate(): string
    {
        return 'value';
    }

    public function notIgnored(): array
    {
        return [false, true];
    }
}
