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

namespace Infection\Command\Git;

use Infection\Command\BaseCommand;
use Infection\Command\Git\Option\BaseOption;
use Infection\Command\Git\Option\FilterOption;
use Infection\Command\Option\ConfigurationOption;
use Infection\Configuration\SourceFilter\GitDiffFilter;
use Infection\Configuration\SourceFilter\IncompleteGitDiffFilter;
use Infection\Console\IO;
use Override;
use function sprintf;
use Symfony\Component\Console\Output\OutputInterface;
use Webmozart\Assert\Assert;

/**
 * @internal
 */
final class GitDiffCommand extends BaseCommand
{
    public function __construct()
    {
        parent::__construct('git:diff');
    }

    #[Override]
    protected function configure(): void
    {
        $this->setDescription('Writes a Git diff without context lines to stdout for use with --git-diff-file. Paths are relative to the repository root.');
        $this->setHelp('Example: <comment>infection git:diff --base=origin/main > changes.diff</comment>');

        ConfigurationOption::addOption($this);
        BaseOption::addOption($this);
        FilterOption::addOption($this);
    }

    #[Override]
    protected function executeCommand(IO $io): bool
    {
        $output = $io->getOutput();
        $logger = LoggerFactory::create($output);

        $container = $this->getApplication()->getContainer()->withValues(
            logger: $logger,
            output: $output,
            configFile: ConfigurationOption::get($io),
            sourceFilter: new IncompleteGitDiffFilter(
                FilterOption::get($io),
                BaseOption::get($io),
            ),
        );

        $configuration = $container->getConfiguration();
        $filter = $configuration->sourceFilter->fileFilter;
        Assert::isInstanceOf($filter, GitDiffFilter::class, 'Expected a resolved Git diff filter.');

        $logger->notice(
            sprintf('Using the reference "%s".', $filter->base),
        );

        $diff = $container->getGit()->getDiff(
            $filter->value,
            $filter->base,
            $configuration->source->directories,
            $configuration->source->basePath,
        );

        $output->write($diff, options: OutputInterface::OUTPUT_RAW);

        return true;
    }
}
