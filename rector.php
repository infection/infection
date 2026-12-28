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

use Infection\Tests\AutoReview\Rector\CountArrayToEmptyArrayComparisonRector\CountArrayToEmptyArrayComparisonRector;
use Infection\Tests\AutoReview\Rector\VarTagOnParameterToParamTagRector\VarTagOnParameterToParamTagRector;
use Rector\Caching\ValueObject\Storage\FileCacheStorage;
use Rector\CodeQuality\Rector\CallLike\AddNameToBooleanArgumentRector;
use Rector\CodeQuality\Rector\FunctionLike\SimplifyUselessVariableRector;
use Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector;
use Rector\CodeQuality\Rector\If_\SimplifyIfReturnBoolRector;
use Rector\CodeQuality\Rector\Include_\AbsolutizeRequireAndIncludePathRector;
use Rector\CodingStyle\Rector\String_\SimplifyQuoteEscapeRector;
use Rector\CodingStyle\Rector\String_\UseClassKeywordForClassNameResolutionRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedConstructorParamRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPrivateMethodParameterRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPrivateMethodRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPublicMethodParameterRector;
use Rector\DeadCode\Rector\If_\RemoveAlwaysTrueIfConditionRector;
use Rector\DeadCode\Rector\Stmt\RemoveUnreachableStatementRector;
use Rector\DeadCode\Rector\Switch_\RemoveDuplicatedCaseInSwitchRector;
use Rector\Instanceof_\Rector\Ternary\FlipNegatedTernaryInstanceofRector;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;
use Rector\PHPUnit\CodeQuality\Rector\ClassMethod\AddInstanceofAssertForNullableInstanceRector;
use Rector\PHPUnit\CodeQuality\Rector\ClassMethod\DataProviderArrayItemsNewLinedRector;
use Rector\PHPUnit\CodeQuality\Rector\ClassMethod\NoSetupWithParentCallOverrideRector;
use Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertCompareOnCountableWithMethodToAssertCountRector;
use Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertComparisonToSpecificMethodRector;
use Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertEmptyNullableObjectToAssertInstanceofRector;
use Rector\PHPUnit\CodeQuality\Rector\MethodCall\FlipAssertRector;
use Rector\PHPUnit\CodeQuality\Rector\MethodCall\MergeWithCallableAndWillReturnRector;
use Rector\PHPUnit\PHPUnit120\Rector\Class_\AllowMockObjectsForDataProviderRector;
use Rector\Privatization\Rector\ClassMethod\PrivatizeFinalClassMethodRector;
use Rector\Privatization\Rector\MethodCall\PrivatizeLocalGetterToPropertyRector;
use Rector\Privatization\Rector\Property\PrivatizeFinalClassPropertyRector;
use Rector\Symfony\Symfony61\Rector\Class_\CommandConfigureToAttributeRector;
use Rector\TypeDeclaration\Rector\ClassMethod\AddReturnTypeDeclarationBasedOnParentClassMethodRector;
use Rector\TypeDeclaration\Rector\Property\TypedPropertyFromAssignsRector;
use Rector\TypeDeclarationDocblocks\Rector\Class_\ClassMethodArrayDocblockParamFromLocalCallsRector;
use Rector\TypeDeclarationDocblocks\Rector\Class_\DocblockVarArrayFromGetterReturnRector;
use Rector\TypeDeclarationDocblocks\Rector\Class_\DocblockVarArrayFromPropertyDefaultsRector;
use Rector\TypeDeclarationDocblocks\Rector\Class_\DocblockVarFromParamDocblockInConstructorRector;
use Rector\TypeDeclarationDocblocks\Rector\ClassMethod\AddParamArrayDocblockFromAssignsParamToParamReferenceRector;
use Rector\TypeDeclarationDocblocks\Rector\ClassMethod\AddParamArrayDocblockFromDimFetchAccessRector;
use Rector\TypeDeclarationDocblocks\Rector\ClassMethod\AddReturnDocblockForArrayDimAssignedObjectRector;
use Rector\TypeDeclarationDocblocks\Rector\ClassMethod\AddReturnDocblockForCommonObjectDenominatorRector;
use Rector\TypeDeclarationDocblocks\Rector\ClassMethod\AddReturnDocblockForJsonArrayRector;
use Rector\TypeDeclarationDocblocks\Rector\ClassMethod\DocblockGetterReturnArrayFromPropertyDocblockVarRector;
use Rector\TypeDeclarationDocblocks\Rector\Property\MergePhpstanDocTagIntoNativeRector;

$cacheNamespace = require __DIR__ . '/devTools/cache-namespace.php';

$skippedPaths = [
    __DIR__ . '/src/PhpParser/NodeDumper/NodeDumper.php',
    __DIR__ . '/tests/benchmark/MutationGenerator/sources',
    __DIR__ . '/tests/benchmark/Tracing/benchmark-source',
    __DIR__ . '/tests/benchmark/Tracing/coverage',
    __DIR__ . '/tests/phpunit/Architecture/PHPat/Selector/ClassWithNoArgumentPrivateConstructor/Fixtures',
    __DIR__ . '/tests/phpunit/Architecture/PHPat/Selector/HasInheritDoc/Fixtures',
    __DIR__ . '/tests/phpunit/Architecture/PHPat/Selector/StaticOrConstOnlyClass/Fixtures',
    __DIR__ . '/tests/phpunit/Architecture/PHPat/Selector/Support/Analyser/DetectConcreteClassMeaningfulImplementationVisitor/Fixture',
    __DIR__ . '/tests/phpunit/Architecture/PHPat/Selector/Support/Analyser/PublicPropertyAnalysisTest/Fixtures',
    __DIR__ . '/tests/phpunit/Architecture/PHPat/Selector/PHPUnitTestRequiringIoWithoutIntegrationGroup/Fixtures/CoveredClassWithoutIo.php',
];

$config = RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests/Architecture',
        __DIR__ . '/tests/benchmark',
        __DIR__ . '/tests/phpunit',
    ])
    ->withCache(
        cacheClass: FileCacheStorage::class,
        cacheDirectory: __DIR__ . '/var/cache/rector/' . $cacheNamespace,
    )
    ->withPhpSets(php83: true)
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        phpunitCodeQuality: true,
        typeDeclarations: true,
    )
    ->withImportNames(
        importShortClasses: true,
        partialImports: ['PhpParser\Node'],
    )
    ->withRules([
        AddNameToBooleanArgumentRector::class,
        AddParamArrayDocblockFromAssignsParamToParamReferenceRector::class,
        AddReturnDocblockForArrayDimAssignedObjectRector::class,
        AddReturnDocblockForCommonObjectDenominatorRector::class,
        AddReturnDocblockForJsonArrayRector::class,
        AddParamArrayDocblockFromDimFetchAccessRector::class,
        AllowMockObjectsForDataProviderRector::class,
        ClassMethodArrayDocblockParamFromLocalCallsRector::class,
        CommandConfigureToAttributeRector::class,
        CountArrayToEmptyArrayComparisonRector::class,
        DocblockGetterReturnArrayFromPropertyDocblockVarRector::class,
        DocblockVarArrayFromGetterReturnRector::class,
        DocblockVarArrayFromPropertyDefaultsRector::class,
        DocblockVarFromParamDocblockInConstructorRector::class,
        MergePhpstanDocTagIntoNativeRector::class,
        PrivatizeFinalClassMethodRector::class,
        PrivatizeFinalClassPropertyRector::class,
        PrivatizeLocalGetterToPropertyRector::class,
        SimplifyQuoteEscapeRector::class,
        TypedPropertyFromAssignsRector::class,
        UseClassKeywordForClassNameResolutionRector::class,
        VarTagOnParameterToParamTagRector::class,
    ])
    ->withConfiguredRule(
        ClassPropertyAssignToConstructorPromotionRector::class,
        [
            'inline_public' => false,
            'rename_property' => true,
            'allow_model_based_classes' => true,
        ],
    )
    ->withSkip([
        'Rector\PHPUnit\CodeQuality\Rector\ClassMethod\BareCreateMockAssignToDirectUseRector',
        AbsolutizeRequireAndIncludePathRector::class,
        AddInstanceofAssertForNullableInstanceRector::class,
        AddNameToBooleanArgumentRector::class => [
            // Keep cosmetic differences from the vendored sebastian/diff implementation to a minimum.
            __DIR__ . '/src/Differ/UnifiedDiffOutputBuilder.php',
        ],
        AddReturnTypeDeclarationBasedOnParentClassMethodRector::class => [
            __DIR__ . '/tests/phpunit/Fixtures/Console/FakeOutputSymfony5.php',
        ],
        ExplicitNullableObjectInstanceRector::class,
        AssertCompareOnCountableWithMethodToAssertCountRector::class,
        AssertComparisonToSpecificMethodRector::class => [
            // The e2e fixtures use various PHPUnit versions and their asserts are written on purpose.
            __DIR__ . '/tests/e2e/',
        ],
        AssertEmptyNullableObjectToAssertInstanceofRector::class,
        CountArrayToEmptyArrayComparisonRector::class => [
            // Keep cosmetic differences from the vendored sebastian/diff implementation to a minimum.
            __DIR__ . '/src/Differ/UnifiedDiffOutputBuilder.php',
        ],
        DataProviderArrayItemsNewLinedRector::class,
        // The rule's heuristic is generally incorrect because a literal can be the actual value.
        FlipAssertRector::class,
        FlipNegatedTernaryInstanceofRector::class,
        MergeWithCallableAndWillReturnRector::class => [
            __DIR__ . '/tests/phpunit/Mutation/FileMutationGeneratorTest.php',
        ],
        NoSetupWithParentCallOverrideRector::class,
        ReadOnlyPropertyRector::class => [
            // property can't be readonly as it's returned by reference and may be updated
            __DIR__ . '/src/TestFramework/Tracing/Trace/TestLocations.php',
        ],
        RemoveAlwaysTrueIfConditionRector::class => [
            __DIR__ . '/tests/phpunit/Fixtures/',
        ],
        RemoveDuplicatedCaseInSwitchRector::class => [
            __DIR__ . '/tests/phpunit/Fixtures/',
        ],
        RemoveUnreachableStatementRector::class => [
            __DIR__ . '/tests/phpunit/TestFramework/Coverage/JUnit/JUnitTestExecutionInfoAdderTest.php',
        ],
        RemoveUnusedConstructorParamRector::class => [
            __DIR__ . '/tests/phpunit/Fixtures/',
        ],
        RemoveUnusedPrivateMethodRector::class => [
            __DIR__ . '/src/Git/CommandLineGit.php',
        ],
        RemoveUnusedPrivateMethodParameterRector::class => [
            __DIR__ . '/tests/phpunit/Fixtures/',
        ],
        RemoveUnusedPublicMethodParameterRector::class => [
            __DIR__ . '/src/StaticAnalysis/StaticAnalysisToolTypes.php',
            __DIR__ . '/tests/phpunit/Fixtures/',
        ],
        SimplifyIfReturnBoolRector::class => [
            __DIR__ . '/src/Process/OriginalPhpProcess.php',
        ],
        SimplifyQuoteEscapeRector::class => [
            // Keep the quote pairs written in the same style.
            __DIR__ . '/src/TestFramework/PhpUnit/CommandLine/TestFrameworkExtraArgs.php',
        ],
        SimplifyUselessVariableRector::class => [
            __DIR__ . '/src/StaticAnalysis/StaticAnalysisToolTypes.php',
        ],
        UseClassKeywordForClassNameResolutionRector::class => [
            // Keep the generated PHP code readable as a single string.
            __DIR__ . '/src/TestFramework/PhpUnit/Config/Builder/MutationConfigBuilder.php',
        ],
    ])
;

foreach ($skippedPaths as $skippedPath) {
    if (\file_exists($skippedPath)) {
        $config = $config->withSkipPath($skippedPath);
    }
}

return $config;
