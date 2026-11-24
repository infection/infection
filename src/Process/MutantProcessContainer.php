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

use function array_key_last;
use Closure;
use Infection\Mutant\DetectionStatus;
use Infection\Mutant\EvaluationAttemptResult;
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

    private ?DetectionStatus $completedStatus = null;

    private ?MutantExecutionResult $finalResult = null;

    private int $nextEvaluationIndex = 0;

    /**
     * @param non-empty-list<MutantProcessFactory> $factories
     */
    private function __construct(
        private readonly Mutant $mutant,
        private array $factories,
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

        return $this->hasNextEvaluation();
    }

    public function createNext(): MutantProcess|EvaluationAttemptResult
    {
        $this->assertResultNotRetrieved();

        if ($this->current instanceof self && $this->current->hasNext()) {
            return $this->current->createNext();
        }

        Assert::true($this->hasNextEvaluation(), 'Cannot start another attempt without a pending evaluation.');

        $this->current = $this->evaluate($this->nextEvaluationIndex);
        $this->completedStatus = null;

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

        [$status, $history] = $this->recordCompletedEvaluation();

        return $this->finalResult ??= MutantExecutionResult::createFromEvaluation(
            $this->mutant,
            $status,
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

    /**
     * Checks for a follow-up in this container once the current evaluator has finished.
     */
    private function hasNextEvaluation(): bool
    {
        [$status] = $this->recordCompletedEvaluation();

        if ($status !== DetectionStatus::ESCAPED) {
            return false;
        }

        return isset($this->factories[$this->nextEvaluationIndex]);
    }

    /**
     * @return array{DetectionStatus, non-empty-list<MutantProcess|EvaluationAttemptResult>}
     */
    private function recordCompletedEvaluation(): array
    {
        $history = $this->computeHistory();

        if ($this->completedStatus === null) {
            $lastProcess = $history[array_key_last($history)];
            $status = $lastProcess instanceof EvaluationAttemptResult
                ? $lastProcess->detectionStatus
                : $lastProcess->getResult();

            $this->evaluationHistory = $history;
            $this->completedStatus = $status instanceof SuspiciousResult ? DetectionStatus::ERROR : $status;
        }

        return [$this->completedStatus, $history];
    }

    /**
     * @return non-empty-list<MutantProcess|EvaluationAttemptResult>
     */
    private function computeHistory(): array
    {
        $history = $this->evaluationHistory;

        if ($this->completedStatus !== null) {
            Assert::notEmpty($history, 'The recorded evaluation must have at least one process in the history.');

            return $history;
        }

        $attempt = $this->current;
        Assert::notNull($attempt, 'Cannot record an evaluation before its first attempt has been created.');

        if ($attempt instanceof self) {
            // The caller has checked for nested follow-ups, so the child's history is complete.
            return [
                ...$history,
                ...$attempt->computeHistory(),
            ];
        }

        return [...$history, $attempt];
    }

    private function assertCanAppend(): void
    {
        $this->assertResultNotRetrieved();
        Assert::null($this->completedStatus, 'Cannot append an evaluation after the current evaluation has been recorded.');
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
