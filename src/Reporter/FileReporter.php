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

namespace Infection\Reporter;

use function implode;
use function in_array;
use Infection\Report\Framework\Writer\CollectingFileWriter;
use Infection\Report\Framework\Writer\FileWriter;
use Infection\Report\Framework\Writer\ReportFilePathCollector;
use const PHP_EOL;
use Psr\Log\LoggerInterface;
use function Safe\file_put_contents;
use function sprintf;
use function str_starts_with;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * @internal
 */
final readonly class FileReporter implements Reporter
{
    public const array ALLOWED_PHP_STREAMS = ['php://stdout', 'php://stderr', 'php://output'];

    private CollectingFileWriter $writer;

    public function __construct(
        private string $filePath,
        Filesystem $fileSystem,
        private LineMutationTestingResultsReporter $lineReporter,
        private LoggerInterface $logger,
        ReportFilePathCollector $collector,
    ) {
        $this->writer = new CollectingFileWriter(
            new FileWriter($fileSystem, $filePath),
            $collector,
        );
    }

    public function report(): void
    {
        $content = implode(PHP_EOL, $this->lineReporter->getLines());

        // If the output should be written to a stream then just write it directly
        if (str_starts_with($this->filePath, 'php://')) {
            if (in_array($this->filePath, self::ALLOWED_PHP_STREAMS, true)) {
                file_put_contents($this->filePath, $content);
            } else {
                // The Symfony filesystem component doesn't support using streams so provide a
                // sensible error message
                $this->logger->error(sprintf(
                    '<error>The only streams supported are "%s". Got "%s"</error>',
                    implode('", "', self::ALLOWED_PHP_STREAMS),
                    $this->filePath,
                ));
            }

            return;
        }

        try {
            $this->writer->write($content);
        } catch (IOException $exception) {
            $this->logger->error(sprintf(
                '<error>%s</error>',
                $exception->getMessage(),
            ));
        }
    }
}
