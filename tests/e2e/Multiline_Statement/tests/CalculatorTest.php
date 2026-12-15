<?php declare(strict_types=1);

namespace MultilineStatement;

use PHPUnit\Framework\TestCase;

final class CalculatorTest extends TestCase
{
    /** @var Calculator */
    private $calculator;

    public function setUp(): void
    {
        parent::setUp();
        $this->calculator = new Calculator();
    }

    public function testCalculateInMultipleLines(): void
    {
        $result = $this->calculator->calculateInMultipleLines(110);

        $this->assertGreaterThanOrEqual(110., $result);
    }

    public function testCalculateInMultipleLinesCustom(): void
    {
        $result = $this->calculator->calculateInMultipleLines(110, 200, 300);

        $this->assertSame(165., $result);
    }

    public function testCalculateInSingleLine(): void
    {
        $result = $this->calculator->calculateInSingleLine(110);

        $this->assertGreaterThanOrEqual(110., $result);
    }

    public function testCalculateInMultipleLinesFloat(): void
    {
        $result = $this->calculator->calculateInMultipleLines(10.5);

        $this->assertSame(10.5, $result);
    }

    public function testCalculateInSingleLineFloat(): void
    {
        $result = $this->calculator->calculateInSingleLine(10.5);

        $this->assertSame(10.5, $result);
    }

    public function testCalculationsAreTheSame(): void
    {
        $value = 100;

        $multipleLineResult = $this->calculator->calculateInMultipleLines($value);
        $singleLineResult = $this->calculator->calculateInSingleLine($value);

        $this->assertSame($multipleLineResult, $singleLineResult);
    }
}
