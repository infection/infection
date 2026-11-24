<?php
/**
 * This code is licensed under the BSD 3-Clause License.
 *
 * Copyright (c) 2017, Maks Rafalko
 * All rights reserved.
 *
 * Redistribution and use in source and binary forms, with or without
 * modification, are permitted provided that the following conditions are met:
 *
 * * Redistributions of source code must retain the above copyright notice, this
 *   list of conditions and the following disclaimer.
 *
 * * Redistributions in binary form must reproduce the above copyright notice,
 *   this list of conditions and the following disclaimer in the documentation
 *   and/or other materials provided with the distribution.
 *
 * * Neither the name of the copyright holder nor the names of its
 *   contributors may be used to endorse or promote products derived from
 *   this software without specific prior written permission.
 *
 * THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS"
 * AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE
 * IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
 * DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT HOLDER OR CONTRIBUTORS BE LIABLE
 * FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL
 * DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR
 * SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER
 * CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY,
 * OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE
 * OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
 */

declare(strict_types=1);

namespace Infection\Process;

use function array_map;
use Closure;
use Infection\Mutant\EvaluationAttemptResult;
use Infection\Mutant\EvaluationStrategy\Action\FinishEvaluation;
use Infection\Mutant\EvaluationStrategy\Action\RunEvaluation;
use Infection\Mutant\EvaluationStrategy\EvaluationStrategy;
use Infection\Mutant\EvaluationStrategy\SequentialEvaluationStrategy;
use Infection\Mutant\Mutant;
use Infection\Mutant\MutantExecutionResult;
use Infection\TestFramework\Contracts\Mutant\SuspiciousResult;
use Webmozart\Assert\Assert;
use Webmozart\Assert\InvalidArgumentException;

/**
 * @phpstan-type MutantProcessFactory = Closure(): (MutantProcess|EvaluationAttemptResult|self)
 *
 * @internal
 * @final
 */
class MutantProcessContainer
{
    private ?float $directResultFinishedAt = null;

    private ?float $scheduledAt = null;

    private MutantProcess|EvaluationAttemptResult|self|null $current = null;

    /**
     * @var list<MutantProcess|EvaluationAttemptResult>
     */
    private array $evaluationHistory = [];

    private RunEvaluation|FinishEvaluation|null $decision = null;

    private ?MutantExecutionResult $finalResult = null;

    private int $nextEvaluationIndex = 0;

    /**
     * @param non-empty-list<MutantProcessFactory> $factories
     */
    private function __construct(
        private readonly Mutant $mutant,
        private array $factories,
        private EvaluationStrategy $strategy = new SequentialEvaluationStrategy(),
    ) {
    }

    /**
     * @param MutantProcessFactory $factory
     */
    public static function from(Mutant $mutant, Closure $factory): self
    {
        return new self($mutant, [$factory]);
    }

    /**
     * @param MutantProcessFactory $factory
     */
    public function append(Closure $factory): self
    {
        $this->assertCanAppend();

        $this->factories[] = $factory;

        return $this;
    }

    public function getMutant(): Mutant
    {
        return $this->mutant;
    }

    public function isCold(): bool
    {
        return $this->current === null;
    }

    public function withStrategy(EvaluationStrategy $strategy): self
    {
        Assert::true($this->isCold(), 'Cannot replace an evaluation strategy after evaluation has started.');

        $clone = clone $this;
        $clone->strategy = $strategy;

        return $clone;
    }

    public function getCurrent(): MutantProcess|EvaluationAttemptResult
    {
        $this->current ??= $this->evaluate(0);

        return $this->current instanceof self
            ? $this->current->getCurrent()
            : $this->current;
    }

    public function hasNext(): bool
    {
        $this->getCurrent();

        if ($this->current instanceof self && $this->current->hasNext()) {
            return true;
        }

        return $this->decide() instanceof RunEvaluation;
    }

    public function createNext(): MutantProcess|EvaluationAttemptResult
    {
        $this->assertResultNotRetrieved();

        if ($this->current instanceof self && $this->current->hasNext()) {
            return $this->current->createNext();
        }

        Assert::true($this->decide() instanceof RunEvaluation, 'Cannot start another attempt without a pending evaluation.');

        $this->current = $this->evaluate($this->nextEvaluationIndex);
        $this->decision = null;

        return $this->getCurrent();
    }

    public function markDirectResultFinished(float $finishedAt): void
    {
        $this->directResultFinishedAt = $finishedAt;
    }

    public function markAsScheduled(float $scheduledAt): void
    {
        // A follow-up test-framework reuses the container, so its queue wait belongs to the same evaluation.
        $this->scheduledAt ??= $scheduledAt;
    }

    public function getMutantExecutionResult(): MutantExecutionResult
    {
        $this->assertCanFinalize();

        $scheduledAt = $this->scheduledAt;

        if ($scheduledAt === null) {
            throw new InvalidArgumentException('Cannot finalize a mutant evaluation that was never scheduled.');
        }

        $decision = $this->decide();
        Assert::isInstanceOf($decision, FinishEvaluation::class, 'Only a finish decision permits construction of a mutant result.');
        $history = $this->evaluationHistory;
        Assert::notEmpty($history, 'A completed evaluation must retain at least one attempt.');

        return $this->finalResult ??= MutantExecutionResult::createFromEvaluation(
            $this->mutant,
            $decision->detectionStatus,
            $history,
            $scheduledAt,
            $this->directResultFinishedAt,
        );
    }

    private function evaluate(int $index): MutantProcess|EvaluationAttemptResult|self
    {
        $attempt = ($this->factories[$index])();
        $this->nextEvaluationIndex = $index + 1;

        return $attempt;
    }

    private function decide(): RunEvaluation|FinishEvaluation
    {
        if ($this->decision !== null) {
            return $this->decision;
        }

        $attempt = $this->current;
        Assert::notNull($attempt, 'Cannot record an evaluation before its first attempt has been created.');

        // A nested container owns its follow-ups. Its complete history contributes to the outer decision.
        $history = [
            ...$this->evaluationHistory,
            ...($attempt instanceof self ? $attempt->evaluationHistory : [$attempt]),
        ];
        Assert::notEmpty($history, 'A completed evaluation must retain at least one attempt.');

        $hasNextEvaluation = isset($this->factories[$this->nextEvaluationIndex]);
        $decision = $this->strategy->decide(array_map(self::observe(...), $history), $hasNextEvaluation);
        Assert::true(
            $decision instanceof FinishEvaluation || $decision instanceof RunEvaluation,
            'The evaluation strategy returned an unsupported action.',
        );

        if ($decision instanceof RunEvaluation) {
            Assert::true($hasNextEvaluation, 'The strategy requested another evaluation after the configured sequence ended.');
        }

        $this->evaluationHistory = $history;

        return $this->decision = $decision;
    }

    private static function observe(MutantProcess|EvaluationAttemptResult $attempt): EvaluationAttemptResult|SuspiciousResult
    {
        if ($attempt instanceof EvaluationAttemptResult) {
            return $attempt;
        }

        $result = $attempt->getResult();

        return $result instanceof SuspiciousResult
            ? $result
            : new EvaluationAttemptResult($attempt->getTestFrameworkName(), $result);
    }

    private function assertCanAppend(): void
    {
        $this->assertResultNotRetrieved();
        Assert::null($this->decision, 'Cannot append an evaluation after the current evaluation has been recorded.');
    }

    private function assertResultNotRetrieved(): void
    {
        Assert::null($this->finalResult, 'Cannot change the evaluation after retrieving the final mutant result.');
    }

    private function assertCanFinalize(): void
    {
        Assert::false($this->isCold(), 'Cannot finalize a mutant before evaluation has started.');
        Assert::false($this->hasNext(), 'Cannot finalize a mutant while another evaluation attempt is pending.');
    }
}
