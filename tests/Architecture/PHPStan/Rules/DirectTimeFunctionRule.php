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

use function in_array;
use Override;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function sprintf;
use function strtolower;
use Symfony\Component\Filesystem\Path;

/**
 * @implements Rule<FuncCall>
 */
final readonly class DirectTimeFunctionRule implements Rule
{
    private const array TIME_FUNCTIONS = [
        'date_create',
        'date_create_immutable',
        'gettimeofday',
        'hrtime',
        'microtime',
        'sleep',
        'time',
        'time_nanosleep',
        'time_sleep_until',
        'usleep',
        'safe\\date_create',
        'safe\\date_create_immutable',
        'safe\\time_nanosleep',
        'safe\\time_sleep_until',
    ];

    public function __construct(
        private string $sourceDirectory,
        private ReflectionProvider $reflectionProvider,
    ) {
    }

    #[Override]
    public function getNodeType(): string
    {
        return FuncCall::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $name = $node->name;

        if (!$this->isNamedFunctionInSource($name, $scope)) {
            return [];
        }

        $function = $this->reflectionProvider->resolveFunctionName($name, $scope);

        if (!self::isTimeFunction($function)) {
            return [];
        }

        return [self::createTimeFunctionError($function)];
    }

    /**
     * @phpstan-assert-if-true =Name $name
     */
    private function isNamedFunctionInSource(Node\Expr|Name $name, Scope $scope): bool
    {
        return $name instanceof Name
            && Path::isBasePath($this->sourceDirectory, $scope->getFile());
    }

    /**
     * @phpstan-assert-if-true =string $function
     */
    private static function isTimeFunction(?string $function): bool
    {
        return $function !== null
            && in_array(strtolower($function), self::TIME_FUNCTIONS, true);
    }

    private static function createTimeFunctionError(string $function): IdentifierRuleError
    {
        $message = sprintf('Inject a clock instead of using %s().', $function);

        return RuleErrorBuilder::message($message)
            ->identifier('infection.directTimeFunction')
            ->build()
        ;
    }
}
