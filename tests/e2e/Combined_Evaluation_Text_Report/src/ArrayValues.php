<?php

declare(strict_types=1);

namespace Combined_Evaluation_Text_Report;

final class ArrayValues
{
    /**
     * @param array<string, string> $values
     * @return list<string>
     */
    public static function asList(array $values): array
    {
        return array_values($values);
    }

    /**
     * @param array<string, string> $values
     * @return array<string>
     */
    public static function asArray(array $values): array
    {
        return array_values($values);
    }
}
