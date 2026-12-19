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

namespace Infection\Command\Debug;

use function array_map;
use function count;
use function explode;
use Infection\Command\BaseCommand;
use Infection\Command\Git\LoggerFactory;
use Infection\Command\Git\Option\BaseOption;
use Infection\Command\Option\ConfigurationOption;
use Infection\Command\Option\PathsArgument;
use Infection\Command\Option\SourceFilterOptions;
use Infection\Configuration\Configuration;
use Infection\Console\IO;
use Infection\Container\Container;
use Infection\Differ\ChangedLinesRange;
use Infection\FileSystem\FileSystem;
use Infection\FileSystem\Locator\FileOrDirectoryNotFound;
use Infection\PhpParser\Visitor\AddIdToTraversedNodesVisitor\AddIdToTraversedNodesVisitor;
use Infection\PhpParser\Visitor\MarkTraversedNodesAsVisitedVisitor;
use Infection\Source\Exception\NoSourceFound;
use Infection\Source\MatcherLine\SimpleSourceLineMatcher;
use Infection\Source\MatcherLine\SourceLineMatcher;
use Infection\TestFramework\Tracing\Trace\EmptyTrace;
use Override;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use Psr\Log\LoggerInterface;
use SplFileObject;
use function sprintf;
use function str_replace;
use Symfony\Component\Console\Formatter\OutputFormatterStyle;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Filesystem\Path;
use function trim;
use Webmozart\Assert\Assert;

/**
 * @internal
 */
final class DumpAstCommand extends BaseCommand
{
    private const string NAME = 'debug:dump-ast';

    private const string FILE_PATH_ARGUMENT = 'file';

    private const string SHOW_ATTRIBUTES = 'show-attributes';

    private const string CHANGED_LINES_RANGES = 'changed-lines-ranges';

    private const int CHANGED_LINES_PARTS_COUNT = 2;

    public function __construct(
        private readonly FileSystem $fileSystem,
    ) {
        parent::__construct(self::NAME);
    }

    // @infection-ignore-all
    #[Override]
    protected function configure(): void
    {
        $this->setDescription('Dumps the AST of a given file.');
        $this->setHelp(
            <<<HELP
                This command will parse the file as infection would to generate an enriched AST. It
                will then dump it.

                Pass source symbol selectors after the file to preview which nodes are eligible:
                infection debug:dump-ast src/Differ.php 'Differ::diff' 'Differ::diff::32'
                Selectors enable attributes and line numbers in the dump.

                The dumped format is what is used by Infection for its tests.
                HELP,
        );

        $this->addArgument(
            self::FILE_PATH_ARGUMENT,
            InputArgument::REQUIRED,
            'Path to the file to parse.',
        );
        PathsArgument::addArgument(
            $this,
            'Limit eligible nodes to the given source selectors, for example Differ::diff or Differ::diff::32.',
        );
        $this->addOption(
            self::SHOW_ATTRIBUTES,
            null,
            InputOption::VALUE_NONE,
            'Show all the attributes',
        );
        $this->addOption(
            self::CHANGED_LINES_RANGES,
            null,
            InputOption::VALUE_OPTIONAL,
            'List of changed line ranges. E.g. "10:12,24:30" will indicate that the lines 10, 11, 12, 24, 25, ..., 30 changed.',
        );

        ConfigurationOption::addOption($this);

        SourceFilterOptions::addOption($this);
        BaseOption::addOption($this);
    }

    #[Override]
    protected function executeCommand(IO $io): bool
    {
        $file = $this->getFile($io);
        $shouldShowAttributes = self::shouldShowAttributes($io);
        $changedLinesRanges = self::getChangedLinesRanges($io);
        $configFile = ConfigurationOption::get($io);
        $logger = LoggerFactory::create($io->getOutput());

        self::configureFormatter($io);

        $container = $this->createContainer(
            $logger,
            $io,
            $configFile,
            $changedLinesRanges,
        );

        self::logIgnoredFilters(
            $container->getConfiguration(),
            $logger,
        );

        $showsEligibility = self::shouldShowEligibility(
            $container,
            $changedLinesRanges,
        );

        $nodes = $this->createAst($container, $file);

        $io->write(
            $container->getNodeDumper()->dump(
                $nodes,
                dumpOtherAttributes: $shouldShowAttributes || $showsEligibility,
                decorateNodes: $io->isDecorated(),
                showLineNumbers: $showsEligibility,
            ),
        );

        return true;
    }

    /**
     * @return Node[]
     */
    private function createAst(
        Container $container,
        SplFileObject $file,
    ): array {
        $traverserFactory = $container->getNodeTraverserFactory();

        // This code is akin to EnrichmentTraverseIntegrationTest.
        // It is quite close to the one from FileMutationGenerator, but with a
        // few differences for debugging/testing purposes.
        [$initialStatements] = $container->getFileParser()->parse($file);

        self::addIdsToNodes($initialStatements);

        $traverserFactory
            ->createEnrichmentTraverser(
                $file,
                new EmptyTrace($file),
            )
            ->traverse($initialStatements)
        ;

        return $traverserFactory
            ->createMutationTraverser(
                new MarkTraversedNodesAsVisitedVisitor(),
            )
            ->traverse($initialStatements)
        ;
    }

    private function getFile(IO $io): SplFileObject
    {
        $path = trim((string) $io->getInput()->getArgument(self::FILE_PATH_ARGUMENT));
        Assert::stringNotEmpty(
            $path,
            sprintf(
                'Expected the argument "%s" to be a file path. Got "%s".',
                self::FILE_PATH_ARGUMENT,
                $path,
            ),
        );

        $canonicalPath = Path::canonicalize($path);

        Assert::true(
            $this->fileSystem->isReadableFile($canonicalPath),
            sprintf(
                'Expected "%s" to be a readable file path.',
                str_replace('%', '%%', $canonicalPath),
            ),
        );

        return new SplFileObject($canonicalPath);
    }

    private static function shouldShowAttributes(IO $io): bool
    {
        return (bool) $io->getInput()->getOption(self::SHOW_ATTRIBUTES);
    }

    private static function logIgnoredFilters(
        Configuration $configuration,
        LoggerInterface $logger,
    ): void {
        if ($configuration->testFrameworkExtraOptions !== '') {
            $logger->warning(
                'Test paths and test framework options are ignored by {command} because it does not run tests.',
                ['command' => self::NAME],
            );
        }
    }

    // The --filter warning uses IO directly and bypasses the logger.
    // Route it to stderr here until diagnostic logging is centralized.
    private static function createDiagnosticIo(IO $io): IO
    {
        $output = $io->getOutput();
        $errorOutput = $output instanceof ConsoleOutputInterface
            ? $output->getErrorOutput()
            : $output;

        return new IO(
            $io->getInput(),
            $errorOutput,
        );
    }

    /**
     * @param list<ChangedLinesRange>|null $changedLinesRanges
     *
     * @throws FileOrDirectoryNotFound
     * @throws NoSourceFound
     */
    private static function shouldShowEligibility(
        Container $container,
        ?array $changedLinesRanges,
    ): bool {
        $hasSymbolSelectors = $container->getConfiguration()->sourceFilter->symbolSelectors !== [];

        return $changedLinesRanges === null
            ? $hasSymbolSelectors
            : true;
    }

    /**
     * @return list<ChangedLinesRange>|null
     */
    private static function getChangedLinesRanges(IO $io): ?array
    {
        if (!$io->getInput()->hasParameterOption('--' . self::CHANGED_LINES_RANGES, onlyParams: true)) {
            return null;
        }

        $value = (string) $io->getInput()->getOption(self::CHANGED_LINES_RANGES);

        if ($value === '') {
            return [];
        }

        return array_map(
            self::parseChangedLinesRange(...),
            explode(',', $value),
        );
    }

    private static function parseChangedLinesRange(string $item): ChangedLinesRange
    {
        $parts = explode(':', $item);

        Assert::same(
            count($parts),
            self::CHANGED_LINES_PARTS_COUNT,
            sprintf(
                'Expected a range to follow the pattern "<startLineNumber>:<endLineNumber>". Got "%s".',
                str_replace('%', '%%', $item),
            ),
        );
        Assert::allIntegerish(
            $parts,
            sprintf(
                'Invalid line numbers. Failed for the range "%s".',
                str_replace('%', '%%', $item),
            ),
        );

        $startLine = (int) $parts[0];
        $endLine = (int) $parts[1];

        Assert::natural($startLine);
        Assert::natural($endLine);

        return ChangedLinesRange::create($startLine, $endLine);
    }

    /**
     * @param Node[] $nodes
     */
    private static function addIdsToNodes(array $nodes): void
    {
        (new NodeTraverser(new AddIdToTraversedNodesVisitor()))->traverse($nodes);
    }

    /**
     * @param non-empty-string|null $configFile
     * @param list<ChangedLinesRange>|null $changedLinesRanges
     */
    private function createContainer(
        LoggerInterface $logger,
        IO $io,
        ?string $configFile,
        ?array $changedLinesRanges,
    ): Container {
        $container = $this
            ->getApplication()
            ->getContainer()
            ->withValues(
                logger: $logger,
                output: $io->getOutput(),
                configFile: $configFile,
                withUncovered: true,
                noProgress: true,
                sourceFilter: SourceFilterOptions::get(
                    self::createDiagnosticIo($io),
                    PathsArgument::get($io),
                ),
            )
        ;

        if ($changedLinesRanges !== null) {
            $container = $container->cloneWithService(
                SourceLineMatcher::class,
                new SimpleSourceLineMatcher($changedLinesRanges),
            );
        }

        return $container;
    }

    private static function configureFormatter(IO $io): void
    {
        $formatter = $io->getFormatter();

        $formatter->setStyle(
            'eligible',
            new OutputFormatterStyle(background: 'green'),
        );
    }
}
