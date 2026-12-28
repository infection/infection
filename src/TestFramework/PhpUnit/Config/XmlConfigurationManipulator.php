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

namespace Infection\TestFramework\PhpUnit\Config;

use function array_filter;
use DOMDocument;
use DOMElement;
use DOMNode;
use function explode;
use const FILTER_VALIDATE_URL;
use function filter_var;
use function implode;
use function in_array;
use Infection\TestFramework\PhpUnit\Config\Path\PathReplacer;
use Infection\TestFramework\PhpUnit\Version\Version;
use Infection\TestFramework\XML\SafeDOMXPath;
use function libxml_clear_errors;
use const LIBXML_ERR_ERROR;
use const LIBXML_ERR_FATAL;
use const LIBXML_ERR_WARNING;
use function libxml_get_errors;
use function libxml_use_internal_errors;
use LibXMLError;
use LogicException;
use function sprintf;
use function strtolower;
use Webmozart\Assert\Assert;

/**
 * @internal
 */
final readonly class XmlConfigurationManipulator
{
    /**
     * The `executionOrder` components PHPUnit 13.3+ reports a test runner warning for when the
     * recording of the test run history is disabled https://github.com/sebastianbergmann/phpunit/blob/13.3.0/src/TextUI/Application.php.
     * `duration` is the deprecated alias of `duration-ascending`.
     *
     * @var list<non-empty-string>
     */
    private const array EXECUTION_ORDERS_REQUIRING_TEST_RUN_HISTORY = [
        'defects',
        'duration',
        'duration-ascending',
        'duration-descending',
    ];

    public function __construct(
        private PathReplacer $pathReplacer,
        private string $phpUnitConfigDir,
    ) {
    }

    public function replaceWithAbsolutePaths(SafeDOMXPath $xPath): void
    {
        $queries = [
            '/phpunit/@bootstrap',
            '/phpunit/@cacheDirectory',
            '/phpunit/@cacheResultFile',
            '/phpunit/@extensionsDirectory',
            '/phpunit/@testSuiteLoaderFile',
            '/phpunit/coverage/@cacheDirectory',
            '/phpunit/php/includePath[. != ""]',
            '/phpunit/source/@baseline',
            '//testsuite/@bootstrap',
            '//testsuite/exclude[. != ""]',
            '//directory[. != ""]',
            '//file[. != ""]',
        ];

        foreach ($xPath->queryList(implode('|', $queries)) as $node) {
            $this->pathReplacer->replaceInNode($node);
        }

        // PHPUnit 9 also searches PHP's include_path for extension and listener files.
        foreach ($xPath->queryList('/phpunit/extensions/extension/@file|/phpunit/listeners/listener/@file') as $node) {
            $this->pathReplacer->replaceInNode($node, useIncludePath: true);
        }
    }

    /**
     * Removes existing loggers to improve throughput during MT. Initial test loggers are added through CLI arguments.
     */
    public function removeExistingLoggers(SafeDOMXPath $xPath): void
    {
        foreach ($xPath->queryList('/phpunit/logging|/phpunit/coverage/report') as $node) {
            Assert::isInstanceOf($node, DOMNode::class);
            $node->parentNode?->removeChild($node);
        }
    }

    public function deactivateResultCaching(Version $version, SafeDOMXPath $xPath): void
    {
        // PHPUnit 13.3 deprecated cacheResult in favour of recordTestRunHistory
        if (!$version->usesTestRunHistory()) {
            $this->setAttributeValue($xPath, 'cacheResult', 'false');

            return;
        }

        $this->setAttributeValue($xPath, 'recordTestRunHistory', 'false');

        $this->removeExecutionOrdersRequiringTestRunHistory($xPath);
    }

    public function handleResultCacheAndExecutionOrder(Version $version, SafeDOMXPath $xPath, string $mutationHash, string $tmpDir): void
    {
        // PHPUnit 10 gives cacheDirectory precedence over cacheResultFile. PHPUnit 11 removed cacheResultFile.
        if ($version->supportsCacheDirectory()) {
            // PHPUnit 13.3 deprecated cacheResult in favour of recordTestRunHistory
            $attribute = $version->usesTestRunHistory()
                ? 'recordTestRunHistory'
                : 'cacheResult';

            $this->setAttributeValue($xPath, $attribute, 'true');
            $this->setAttributeValue($xPath, 'cacheDirectory', sprintf('%s/.phpunit.result.cache.%s', $tmpDir, $mutationHash));
            $this->setAttributeValue($xPath, 'executionOrder', 'defects');

            return;
        }

        // starting from PHPUnit 7.3 we can set cache result and "defects" execution order https://github.com/sebastianbergmann/phpunit/blob/7.3.0/phpunit.xsd
        if ($version->supportsDefectsOrder()) {
            $this->setAttributeValue($xPath, 'cacheResult', 'true');
            $this->setAttributeValue($xPath, 'cacheResultFile', sprintf('.phpunit.result.cache.%s', $mutationHash));
            $this->setAttributeValue($xPath, 'executionOrder', 'defects');

            return;
        }

        // from 7.2 to 7.3 we only can set "default" execution order and no cache result https://github.com/sebastianbergmann/phpunit/blob/7.2.0/phpunit.xsd
        if ($version->supportsExecutionOrder()) {
            $this->setAttributeValue($xPath, 'executionOrder', 'default');
        }
    }

    public function deactivateStderrRedirection(SafeDOMXPath $xPath): void
    {
        $this->setAttributeValue($xPath, 'stderr', 'false');
    }

    public function setStopOnFailureOrDefect(Version $version, SafeDOMXPath $xPath): void
    {
        $root = $xPath->getElement('/phpunit');
        $failOnAllIssues = self::isEnabled($root, 'failOnAllIssues');
        $failOnRisky = $failOnAllIssues || self::isEnabled($root, 'failOnRisky');

        // PHPUnit stops on both PHP and PHPUnit warnings, even when only one fails the run.
        $failOnWarnings = $failOnAllIssues || (
            self::isEnabled($root, 'failOnWarning')
            && (
                !$root->hasAttribute('failOnPhpunitWarning')
                || self::isEnabled($root, 'failOnPhpunitWarning')
            )
        );

        // Before PHPUnit 10, stopOnFailure also stopped on errors.
        $separateErrors = $version->requiresSeparateStopOnError();
        $stopOnDefect = $separateErrors && $failOnRisky && $failOnWarnings;
        $stopOnDeprecations = $failOnAllIssues
            || (
                self::isEnabled($root, 'failOnDeprecation')
                && (
                    !$version->requiresBothDeprecationFlagsToStop()
                    || self::isEnabled($root, 'failOnPhpunitDeprecation')
                )
            );

        $conditions = [
            'stopOnDefect' => $stopOnDefect,
            'stopOnFailure' => !$stopOnDefect,
            'stopOnError' => !$stopOnDefect && $separateErrors,
            'stopOnRisky' => !$stopOnDefect && $failOnRisky,
            'stopOnWarning' => !$stopOnDefect && $failOnWarnings,
            'stopOnIncomplete' => $failOnAllIssues || self::isEnabled($root, 'failOnIncomplete'),
            'stopOnSkipped' => $failOnAllIssues || self::isEnabled($root, 'failOnSkipped'),
            'stopOnNotice' => $failOnAllIssues || self::isEnabled($root, 'failOnNotice'),
            'stopOnDeprecation' => $stopOnDeprecations,
        ];

        foreach ($conditions as $attribute => $enabled) {
            if ($enabled) {
                $root->setAttribute($attribute, 'true');
            } else {
                $root->removeAttribute($attribute);
            }
        }
    }

    public function deactivateColours(SafeDOMXPath $xPath): void
    {
        $this->setAttributeValue(
            $xPath,
            'colors',
            'false',
        );
    }

    public function removeExistingPrinters(SafeDOMXPath $xPath): void
    {
        $root = $xPath->getElement('/phpunit');

        // Introduced in 11.3.0
        $root->removeAttribute('testdoxSummary');
        // Introduced in 8.1.0
        $root->removeAttribute('testdox');
        // PHPUnit9<= only
        $root->removeAttribute('printerClass');
        $root->removeAttribute('printerFile');
    }

    /**
     * @param string[] $srcDirs
     * @param string[] $filteredSourceFilesToMutate
     */
    public function addOrUpdateLegacyCoverageWhitelistNodes(SafeDOMXPath $xPath, array $srcDirs, array $filteredSourceFilesToMutate): void
    {
        $this->addOrUpdateCoverageNodes('filter', 'whitelist', $xPath, $srcDirs, $filteredSourceFilesToMutate);
    }

    /**
     * @param string[] $srcDirs
     * @param string[] $filteredSourceFilesToMutate
     */
    public function addOrUpdateCoverageIncludeNodes(SafeDOMXPath $xPath, array $srcDirs, array $filteredSourceFilesToMutate): void
    {
        $this->addOrUpdateCoverageNodes('coverage', 'include', $xPath, $srcDirs, $filteredSourceFilesToMutate);
    }

    /**
     * @param string[] $srcDirs
     * @param string[] $filteredSourceFilesToMutate
     */
    public function addOrUpdateSourceIncludeNodes(SafeDOMXPath $xPath, array $srcDirs, array $filteredSourceFilesToMutate): void
    {
        $this->addOrUpdateCoverageNodes('source', 'include', $xPath, $srcDirs, $filteredSourceFilesToMutate);
    }

    /**
     * @throws InvalidPhpUnitConfiguration
     */
    public function validate(
        Version $version,
        string $configPath,
        SafeDOMXPath $xPath,
    ): void {
        if ($xPath->queryCount('/phpunit') === 0) {
            throw InvalidPhpUnitConfiguration::byRootNode($configPath);
        }

        if ($xPath->queryCount('namespace::xsi') === 0) {
            return;
        }

        $this->validateAgainstSchemaIfNecessary(
            $version,
            $configPath,
            $xPath,
        );
    }

    public function removeDefaultTestSuite(SafeDOMXPath $xPath): void
    {
        $this->removeAttribute(
            $xPath,
            'defaultTestSuite',
        );
    }

    /**
     * PHPUnit 13.3+ can warn when PHP is not configured for development, and one of the settings it
     * checks is `memory_limit=-1` https://github.com/sebastianbergmann/phpunit/issues/6853. The memory
     * limit that `MemoryLimiter` adds to mutant processes triggers this warning, and stopOnDefect then
     * stops the run before any test executes: every mutant is reported as killed.
     *
     * Only use this for mutant processes: the initial test run uses the PHP configuration of the user,
     * so the check is meaningful there. Removing the attribute falls back to PHPUnit's default (`false`),
     * which is why no version check is necessary.
     */
    public function removeWarningWhenPhpIsNotConfiguredForDevelopment(SafeDOMXPath $xPath): void
    {
        $this->removeAttribute(
            $xPath,
            'warnWhenPhpIsNotConfiguredForDevelopment',
        );
    }

    public function addFailOnAttributesIfNotSet(Version $version, SafeDOMXPath $xPath): void
    {
        if (!$version->supportsFailOnAttributes()) {
            return;
        }

        // TODO: On PHPUnit 13.5+, compare --json observations with the initial run to detect
        //   new risky tests and warnings without changing the project's failOn* settings.
        $this->addAttributeIfNotSet('failOnRisky', 'true', $xPath);
        $this->addAttributeIfNotSet('failOnWarning', 'true', $xPath);
    }

    private static function isEnabled(DOMElement $root, string $attribute): bool
    {
        return strtolower($root->getAttribute($attribute)) === 'true';
    }

    /**
     * @throws InvalidPhpUnitConfiguration
     */
    private function validateAgainstSchemaIfNecessary(
        Version $version,
        string $configPath,
        SafeDOMXPath $xPath,
    ): void {
        // PHPUnit 9 and older only print schema errors and can exit successfully even with
        // failOnWarning enabled. PHPUnit 10+ reports them as test runner warnings, which
        // fail Infection's initial run, so avoid resolving external schemas for those versions.
        if ($version->reportsSchemaErrorsAsWarnings()) {
            return;
        }

        $this->validateAgainstSchema(
            $configPath,
            $xPath->document,
            $xPath->queryAttribute('/phpunit/@xsi:noNamespaceSchemaLocation')?->nodeValue,
        );
    }

    /**
     * @throws InvalidPhpUnitConfiguration
     */
    private function validateAgainstSchema(
        string $configPath,
        DOMDocument $document,
        ?string $schema,
    ): void {
        $original = libxml_use_internal_errors(true);

        try {
            libxml_clear_errors();

            if (
                $schema !== null
                && !$document->schemaValidate($this->buildSchemaPath($schema))
            ) {
                throw InvalidPhpUnitConfiguration::byXsdSchema(
                    $configPath,
                    $this->getXmlErrorsString(),
                );
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($original);
        }
    }

    /**
     * @param string[] $srcDirs
     * @param string[] $filteredSourceFilesToMutate
     */
    private function addOrUpdateCoverageNodes(string $parentName, string $listName, SafeDOMXPath $xPath, array $srcDirs, array $filteredSourceFilesToMutate): void
    {
        $coverageNodeExists = $this->nodeExists($xPath, "{$parentName}/{$listName}");

        if ($coverageNodeExists) {
            if ($filteredSourceFilesToMutate === []) {
                // use original phpunit.xml's coverage setting since all files need to be mutated (no filter is set)
                return;
            }

            $this->removeCoverageChildNode($xPath, "{$parentName}/{$listName}");
        }

        $filterNode = $this->getOrCreateNode($xPath, $xPath->document, $parentName);

        $listNode = $xPath->document->createElement($listName);

        if ($filteredSourceFilesToMutate === []) {
            foreach ($srcDirs as $srcDir) {
                $directoryNode = $xPath->document->createElement(
                    'directory',
                    $srcDir,
                );

                $listNode->appendChild($directoryNode);
            }
        } else {
            foreach ($filteredSourceFilesToMutate as $sourceFileRealPath) {
                $directoryNode = $xPath->document->createElement(
                    'file',
                    $sourceFileRealPath,
                );

                $listNode->appendChild($directoryNode);
            }
        }

        $filterNode->appendChild($listNode);
    }

    private function nodeExists(SafeDOMXPath $xPath, string $nodeName): bool
    {
        return $xPath->queryCount(sprintf('/phpunit/%s', $nodeName)) > 0;
    }

    private function createNode(DOMDocument $dom, string $nodeName): DOMElement
    {
        $node = $dom->createElement($nodeName);
        $document = $dom->documentElement;

        Assert::isInstanceOf($document, DOMElement::class);
        $document->appendChild($node);

        return $node;
    }

    private function getXmlErrorsString(): string
    {
        $errorsString = '';
        $errors = libxml_get_errors();

        foreach ($errors as $error) {
            $level = $this->getErrorLevelName($error);
            $errorsString .= sprintf('[%s] %s', $level, $error->message);

            if ($error->file !== '') {
                $errorsString .= sprintf(' in %s (line %s, col %s)', $error->file, $error->line, $error->column);
            }

            $errorsString .= "\n";
        }

        return $errorsString;
    }

    private function buildSchemaPath(string $nodeValue): string
    {
        if (filter_var($nodeValue, FILTER_VALIDATE_URL) !== false) {
            return $nodeValue;
        }

        if ($this->phpUnitConfigDir === '') {
            $schemaPath = $nodeValue;
        } else {
            $schemaPath = sprintf('%s/%s', $this->phpUnitConfigDir, $nodeValue);
        }

        Assert::fileExists($schemaPath, 'Invalid schema path found %s');

        return $schemaPath;
    }

    /**
     * Ordering tests by defects or by duration requires the test run history, which the initial run
     * configuration disables since there is nothing to order by before the first run. PHPUnit ignored
     * that combination silently until 13.3 turned it into a test runner warning, which aborts the
     * initial run because of failOnWarning https://github.com/sebastianbergmann/phpunit/blob/13.3.0/src/TextUI/Application.php
     *
     * Dropping these components is safe because PHPUnit parses the components of `executionOrder`
     * independently from each other: `defects` only sets the defects-first flag, `depends`/`no-depends`
     * only set the dependency resolution and the remaining ones set the order itself. The meaning of
     * the other components is hence untouched; without an order component PHPUnit falls back to its
     * default order.
     */
    private function removeExecutionOrdersRequiringTestRunHistory(SafeDOMXPath $xPath): void
    {
        $node = $xPath->queryAttribute('/phpunit/@executionOrder');

        if ($node === null) {
            return;
        }

        $orders = array_filter(
            explode(',', (string) $node->nodeValue),
            static fn (string $order): bool => !in_array($order, self::EXECUTION_ORDERS_REQUIRING_TEST_RUN_HISTORY, true),
        );

        $node->nodeValue = $orders === [] ? 'default' : implode(',', $orders);
    }

    private function removeAttribute(SafeDOMXPath $xPath, string $name): void
    {
        $nodeList = $xPath->queryList(sprintf(
            '/phpunit/@%s',
            $name,
        ));

        if ($nodeList->length > 0) {
            $document = $xPath->document->documentElement;
            Assert::isInstanceOf($document, DOMElement::class);
            $document->removeAttribute($name);
        }
    }

    private function setAttributeValue(SafeDOMXPath $xPath, string $name, string $value): void
    {
        $node = $xPath
            ->queryAttribute(
                sprintf(
                    '/phpunit/@%s',
                    $name,
                ),
            )
        ;

        if ($node !== null) {
            $node->nodeValue = $value;
        } else {
            $xPath
                ->getElement('/phpunit')
                ->setAttribute($name, $value)
            ;
        }
    }

    private function getErrorLevelName(LibXMLError $error): string
    {
        if ($error->level === LIBXML_ERR_WARNING) {
            return 'Warning';
        }

        if ($error->level === LIBXML_ERR_ERROR) {
            return 'Error';
        }

        if ($error->level === LIBXML_ERR_FATAL) {
            return 'Fatal';
        }

        throw new LogicException(sprintf('Unknown lib XML error level "%s"', $error->level));
    }

    private function removeCoverageChildNode(SafeDOMXPath $xPath, string $nodeQuery): void
    {
        foreach ($xPath->queryList($nodeQuery) as $node) {
            Assert::isInstanceOf($node, DOMNode::class);
            $node->parentNode?->removeChild($node);
        }
    }

    private function getOrCreateNode(SafeDOMXPath $xPath, DOMDocument $dom, string $nodeName): DOMElement
    {
        $node = $xPath->queryElement(sprintf('/phpunit/%s', $nodeName));

        if ($node !== null) {
            return $node;
        }

        return $this->createNode($dom, $nodeName);
    }

    private function addAttributeIfNotSet(string $attribute, string $value, SafeDOMXPath $xPath): bool
    {
        $node = $xPath->queryAttribute(sprintf('/phpunit/@%s', $attribute));

        if ($node !== null) {
            return false;
        }

        $xPath
            ->getElement('/phpunit')
            ->setAttribute($attribute, $value)
        ;

        return true;
    }
}
