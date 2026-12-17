<?php

declare(strict_types=1);

namespace Combined_Evaluation_Text_Report\Test;

use Combined_Evaluation_Text_Report\ArrayValues;
use PHPUnit\Framework\TestCase;

final class ArrayValuesTest extends TestCase
{
    public function testBothMethodsKeepTheValues(): void
    {
        $values = ['a' => 'first', 'b' => 'second'];

        $this->assertContains('first', ArrayValues::asList($values));
        $this->assertContains('first', ArrayValues::asArray($values));
    }
}
