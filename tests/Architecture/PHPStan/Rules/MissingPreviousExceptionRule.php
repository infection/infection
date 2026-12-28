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

namespace Infection\Tests\Architecture\PHPStan\Rules;

use Infection\Tests\Architecture\PHPStan\Parser\CaughtExceptionVisitor;
use function is_string;
use Override;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Symfony\Component\Filesystem\Path;

/**
 * @implements Rule<Node\Expr\Throw_>
 */
final readonly class MissingPreviousExceptionRule implements Rule
{
    public function __construct(
        private string $sourceDirectory,
        private ReflectionProvider $reflectionProvider,
    ) {
    }

    #[Override]
    public function getNodeType(): string
    {
        return Node\Expr\Throw_::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        if (
            !$node->hasAttribute(CaughtExceptionVisitor::ATTRIBUTE)
            || !Path::isBasePath($this->sourceDirectory, $scope->getFile())
        ) {
            return [];
        }

        $call = $node->expr;

        if (!$call instanceof Node\Expr\CallLike || $call->isFirstClassCallable()) {
            return [];
        }

        $caught = $node->getAttribute(CaughtExceptionVisitor::ATTRIBUTE);

        if (is_string($caught) && $this->passesException($call, $caught, $scope)) {
            return [];
        }

        return [
            RuleErrorBuilder::message('Pass the caught exception as the previous exception.')
                ->identifier('infection.missingPreviousException')
                ->build(),
        ];
    }

    private function passesException(Node\Expr\CallLike $call, string $caught, Scope $scope): bool
    {
        $arguments = $call->getArgs();

        foreach ($arguments as $argument) {
            if ($argument->name?->name === 'previous') {
                return self::isCaughtVariable($argument->value, $caught);
            }
        }

        $position = $this->findPreviousPosition($call, $scope);

        if ($position !== null) {
            $previous = $arguments[$position] ?? null;

            return $previous !== null
                && $previous->name === null
                && self::isCaughtVariable($previous->value, $caught);
        }

        // Factories may accept the cause under a different name or be called on the exception itself.
        if ($call instanceof Node\Expr\MethodCall && self::isCaughtVariable($call->var, $caught)) {
            return true;
        }

        foreach ($arguments as $argument) {
            if (self::isCaughtVariable($argument->value, $caught)) {
                return true;
            }
        }

        return false;
    }

    private static function isCaughtVariable(Node\Expr $expression, string $caught): bool
    {
        return $expression instanceof Node\Expr\Variable && $expression->name === $caught;
    }

    private function findPreviousPosition(Node\Expr\CallLike $call, Scope $scope): ?int
    {
        $reflection = match (true) {
            $call instanceof Node\Expr\New_ => $scope->getMethodReflection($scope->getType($call), '__construct'),
            $call instanceof Node\Expr\StaticCall
                && $call->class instanceof Node\Name
                && $call->name instanceof Node\Identifier => $scope->getMethodReflection(
                    $scope->resolveTypeByName($call->class),
                    $call->name->name,
                ),
            $call instanceof Node\Expr\MethodCall
                && $call->name instanceof Node\Identifier => $scope->getMethodReflection(
                    $scope->getType($call->var),
                    $call->name->name,
                ),
            $call instanceof Node\Expr\FuncCall
                && $call->name instanceof Node\Name
                && $this->reflectionProvider->hasFunction($call->name, $scope) => $this->reflectionProvider->getFunction($call->name, $scope),
            default => null,
        };

        if ($reflection === null) {
            return null;
        }

        $signature = ParametersAcceptorSelector::selectFromArgs(
            $scope,
            $call->getArgs(),
            $reflection->getVariants(),
            $reflection->getNamedArgumentsVariants(),
        );

        foreach ($signature->getParameters() as $position => $parameter) {
            if ($parameter->getName() === 'previous') {
                return $position;
            }
        }

        return null;
    }
}
