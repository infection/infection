<?php
declare(strict_types=1);

namespace Infection\Tests\Fixtures\Resource\Time;

use Infection\Resource\Time\TimeFormatter;
use Override;

final class FakeTimeFormatter extends TimeFormatter
{
    public function __construct(private readonly float $seconds)
    {
    }

    #[Override]
    public function toHumanReadableString(float $seconds): string
    {
        return parent::toHumanReadableString($this->seconds);
    }
}
