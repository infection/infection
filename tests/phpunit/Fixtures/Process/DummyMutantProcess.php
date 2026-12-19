<?php

declare(strict_types=1);

namespace Infection\Tests\Fixtures\Process;

use Infection\Mutant\Mutant;
use Infection\TestFramework\Contracts\Mutant\MutantProcessDetectionStatusResolver;
use Infection\Process\MutantProcess;
use Override;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;

final class DummyMutantProcess extends MutantProcess
{
    public function __construct(
        private readonly Process $process,
        Mutant $mutant,
        MutantProcessDetectionStatusResolver $resolver,
        private readonly bool $expectTimeOut
    ) {
        parent::__construct(
            $process,
            $mutant,
            'DummyEvaluator',
            $resolver,
            includeErrorOutput: false,
        );
    }

    #[Override]
    public function getProcess(): Process
    {
        return $this->process;
    }

    #[Override]
    public function markAsTimedOut(): void
    {
        if (!$this->expectTimeOut) {
            Assert::fail(sprintf(
                'Did not expect "%s()" to be called',
                __FUNCTION__
            ));
        }
    }
}
