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

use const FILTER_VALIDATE_FLOAT;
use function filter_var;
use Infection\Command\BaseCommand;
use Infection\Console\IO;
use Infection\Metrics\Percentage\PercentageThresholds;
use Infection\Report\SVG\SvgBadgeDataProducer;
use Infection\Report\SVG\SvgBadgeMetric;
use InvalidArgumentException;
use Override;
use function sprintf;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @internal
 */
final class SvgBadgeCommand extends BaseCommand
{
    private const string SCORE_ARGUMENT = 'score';

    private const string MEDIUM_THRESHOLD_OPTION = 'medium-threshold';

    private const string HIGH_THRESHOLD_OPTION = 'high-threshold';

    private const string METRIC_OPTION = 'metric';

    private const string LABEL_OPTION = 'label';

    public function __construct()
    {
        parent::__construct('debug:svg-badge');
    }

    #[Override]
    protected function configure(): void
    {
        $this->setDescription('Prints an SVG mutation score badge to stdout.');
        $this->setHelp(
            <<<'HELP'
                Preview the SVG badge using a mutation score from 0 to 100.
                If you supply one threshold, the omitted threshold moves when needed to keep them in order.

                    infection debug:svg-badge 45 --high-threshold=40 > badge.svg
                HELP,
        );

        $this->addArgument(
            self::SCORE_ARGUMENT,
            InputArgument::REQUIRED,
            'Mutation score as a percentage.',
        );
        $this->addOption(
            self::METRIC_OPTION,
            null,
            InputOption::VALUE_REQUIRED,
            'Select msi or covered-msi for the preview.',
            SvgBadgeMetric::MSI->value,
        );
        $this->addOption(
            self::LABEL_OPTION,
            null,
            InputOption::VALUE_REQUIRED,
            'Text to show next to the score. Defaults to the label for the selected metric.',
        );
        $this->addOption(
            self::MEDIUM_THRESHOLD_OPTION,
            null,
            InputOption::VALUE_REQUIRED,
            sprintf('Minimum mutation score for the yellow badge (default %s).', PercentageThresholds::DEFAULT_MEDIUM),
        );
        $this->addOption(
            self::HIGH_THRESHOLD_OPTION,
            null,
            InputOption::VALUE_REQUIRED,
            sprintf('Minimum mutation score for the green badge (default %s).', PercentageThresholds::DEFAULT_HIGH),
        );
    }

    #[Override]
    protected function executeCommand(IO $io): bool
    {
        $input = $io->getInput();
        $score = self::parsePercentage($input->getArgument(self::SCORE_ARGUMENT));

        if ($score === false) {
            $io->getErrorStyle()->error('The score must be a number between 0 and 100.');

            return false;
        }

        /** @var string $metricName */
        $metricName = $input->getOption(self::METRIC_OPTION);
        $metric = SvgBadgeMetric::tryFrom($metricName);

        if ($metric === null) {
            $io->getErrorStyle()->error('The metric must be "msi" or "covered-msi".');

            return false;
        }

        $medium = self::parseOptionalThreshold($input->getOption(self::MEDIUM_THRESHOLD_OPTION));
        $high = self::parseOptionalThreshold($input->getOption(self::HIGH_THRESHOLD_OPTION));

        if ($medium === false || $high === false) {
            $io->getErrorStyle()->error('The threshold options must be numbers between 0 and 100.');

            return false;
        }

        try {
            $thresholds = PercentageThresholds::create($medium, $high);
        } catch (InvalidArgumentException $exception) {
            $io->getErrorStyle()->error($exception->getMessage());

            return false;
        }

        /** @var string|null $label */
        $label = $input->getOption(self::LABEL_OPTION);
        $producer = new SvgBadgeDataProducer(
            static fn (): float => $score,
            $thresholds,
            $metric->resolveLabel($label),
        );

        $io->writeln($producer->produce(), OutputInterface::OUTPUT_RAW);

        return true;
    }

    private static function parsePercentage(mixed $value): float|false
    {
        return filter_var(
            $value,
            FILTER_VALIDATE_FLOAT,
            ['options' => ['min_range' => 0, 'max_range' => 100]],
        );
    }

    private static function parseOptionalThreshold(mixed $value): float|false|null
    {
        return $value === null ? null : self::parsePercentage($value);
    }
}
