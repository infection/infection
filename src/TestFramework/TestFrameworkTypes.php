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

namespace Infection\TestFramework;

use Infection\AbstractTestFramework\TestFrameworkAdapterFactory;
use Infection\CannotBeInstantiated;
use Infection\ExtensionInstaller\GeneratedExtensionsConfig;
use Infection\TestFramework\Contracts\TestFrameworkFactory;
use function is_a;
use Webmozart\Assert\Assert;

/**
 * @internal
 */
final class TestFrameworkTypes
{
    use CannotBeInstantiated;

    public const string PHPUNIT = 'phpunit';

    public const string PHPSPEC = 'phpspec';

    public const string CODECEPTION = 'codeception';

    public const string TESTO = 'testo';

    public const string DEBUG = 'debug';

    /**
     * @var string[]
     */
    private static array $defaultTypes = [
        self::PHPUNIT,
        self::PHPSPEC,
        self::CODECEPTION,
        self::TESTO,
        self::DEBUG,
    ];

    /**
     * @param mixed[] $installedExtensions
     *
     * @return string[]
     */
    public static function getTypes(
        array $installedExtensions = GeneratedExtensionsConfig::EXTENSIONS,
    ): array {
        $types = self::$defaultTypes;

        foreach ($installedExtensions as $installedExtension) {
            $factory = $installedExtension['extra']['class'];

            Assert::classExists($factory);

            if (!is_a($factory, TestFrameworkFactory::class, allow_string: true)
                && !is_a($factory, TestFrameworkAdapterFactory::class, allow_string: true)
            ) {
                continue;
            }

            $types[] = $factory::getAdapterName();
        }

        return $types;
    }
}
