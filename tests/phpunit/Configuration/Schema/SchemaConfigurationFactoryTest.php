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

namespace Infection\Tests\Configuration\Schema;

use function array_diff_key;
use function array_fill_keys;
use function array_keys;
use function array_map;
use function array_merge;
use function array_values;
use function implode;
use Infection\Configuration\Entry\Logs;
use Infection\Configuration\Entry\Mago;
use Infection\Configuration\Entry\PhpStan;
use Infection\Configuration\Entry\PhpUnit;
use Infection\Configuration\Entry\Source;
use Infection\Configuration\Entry\StrykerConfig;
use Infection\Configuration\Entry\SvgBadgeConfig;
use Infection\Configuration\Schema\SchemaConfiguration;
use Infection\Configuration\Schema\SchemaConfigurationFactory;
use Infection\Metrics\Percentage\PercentageThresholds;
use Infection\Mutator\ProfileList;
use Infection\Report\SVG\SvgBadgeMetric;
use Infection\TestFramework\TestFrameworkTypes;
use InvalidArgumentException;
use JsonSchema\Validator;
use const PHP_EOL;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function Safe\json_decode;
use function sprintf;
use stdClass;

#[CoversClass(Logs::class)]
#[CoversClass(PhpUnit::class)]
#[CoversClass(Source::class)]
#[CoversClass(StrykerConfig::class)]
#[CoversClass(SchemaConfigurationFactory::class)]
final class SchemaConfigurationFactoryTest extends TestCase
{
    private const string SCHEMA_FILE = 'file://' . __DIR__ . '/../../../../resources/schema.json';

    #[DataProvider('provideRawConfig')]
    public function test_it_can_create_a_config(
        string $json,
        SchemaConfiguration $expected,
    ): void {
        $rawConfig = json_decode($json);

        // Validate the schema here to ensure we are not testing against invalid
        // schemas
        // This statement should be more seen as a safeguard against use testing
        // improbable cases rather than a test in itself
        $this->assertJsonIsSchemaValid($rawConfig);

        $actual = (new SchemaConfigurationFactory())->create(
            '/path/to/config',
            $rawConfig,
        );

        $this->assertEquals($expected, $actual);
    }

    public function test_it_rejects_configuring_both_test_framework_option_names(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot configure both the deprecated "testFrameworkOptions" and "testFrameworkExtraArgs".');

        $rawConfig = json_decode(<<<'JSON'
            {
                "source": {
                    "directories": ["src"]
                },
                "testFrameworkOptions": "",
                "testFrameworkExtraArgs": ""
            }
            JSON);
        $this->assertInstanceOf(stdClass::class, $rawConfig);

        (new SchemaConfigurationFactory())->create(
            '/path/to/config',
            $rawConfig,
        );
    }

    #[DataProvider('svgBadgeStreamProvider')]
    public function test_it_rejects_php_streams_for_the_svg_badge(string|stdClass $destination): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The "logs.svgBadge" option requires a file path.');

        $rawConfig = (object) [
            'source' => (object) ['directories' => ['src']],
            'logs' => (object) ['svgBadge' => $destination],
        ];

        (new SchemaConfigurationFactory())->create('/path/to/config', $rawConfig);
    }

    public static function svgBadgeStreamProvider(): iterable
    {
        yield 'standard output' => ['php://stdout'];

        yield 'stream with whitespace and mixed case' => ['  PHP://stderr  '];

        yield 'stream path in object form' => [(object) ['path' => 'php://stdout']];
    }

    #[DataProvider('svgBadgeConfigProvider')]
    public function test_it_loads_svg_badge_objects(stdClass $badge, SvgBadgeConfig $expected): void
    {
        $rawConfig = (object) [
            'source' => (object) ['directories' => ['src']],
            'logs' => (object) ['svgBadge' => $badge],
        ];
        $this->assertJsonIsSchemaValid($rawConfig);

        $config = (new SchemaConfigurationFactory())->create('/path/to/config', $rawConfig);

        $this->assertEquals($expected, $config->logs->svgBadge);
    }

    public static function svgBadgeConfigProvider(): iterable
    {
        yield 'path with default thresholds' => [
            json_decode('{"path":"badge.svg"}'),
            new SvgBadgeConfig('badge.svg', PercentageThresholds::create()),
        ];

        yield 'custom label and covered MSI' => [
            json_decode('{"path":"badge.svg","label":"API & UI","metric":"covered-msi"}'),
            new SvgBadgeConfig(
                'badge.svg',
                PercentageThresholds::create(),
                SvgBadgeMetric::COVERED_MSI,
                'API & UI',
            ),
        ];

        yield 'medium threshold override' => [
            json_decode('{"path":"badge.svg","thresholds":{"medium":60.5}}'),
            new SvgBadgeConfig('badge.svg', PercentageThresholds::create(medium: 60.5)),
        ];

        yield 'high threshold override' => [
            json_decode('{"path":"badge.svg","thresholds":{"high":80}}'),
            new SvgBadgeConfig('badge.svg', PercentageThresholds::create(high: 80.)),
        ];

        yield 'high threshold below the default medium threshold' => [
            json_decode('{"path":"badge.svg","thresholds":{"high":40}}'),
            new SvgBadgeConfig('badge.svg', PercentageThresholds::create(40., 40.)),
        ];

        yield 'medium threshold above the default high threshold' => [
            json_decode('{"path":"badge.svg","thresholds":{"medium":95}}'),
            new SvgBadgeConfig('badge.svg', PercentageThresholds::create(95., 95.)),
        ];

        yield 'both thresholds overridden' => [
            json_decode('{"path":" badge.svg ","thresholds":{"medium":30,"high":75}}'),
            new SvgBadgeConfig('badge.svg', PercentageThresholds::create(30., 75.)),
        ];
    }

    public function test_it_rejects_a_blank_path_in_an_svg_badge_object(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The "logs.svgBadge.path" option requires a file path.');

        $rawConfig = (object) [
            'source' => (object) ['directories' => ['src']],
            'logs' => (object) ['svgBadge' => (object) ['path' => '  ']],
        ];

        (new SchemaConfigurationFactory())->create('/path/to/config', $rawConfig);
    }

    public static function provideRawConfig(): iterable
    {
        // The schema is given as a JSON here to be closer to how the user configure the schema
        yield 'minimal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
            ]),
        ];

        yield '[source] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src", "lib"]
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(
                    ['src', 'lib'],
                    [],
                ),
            ]),
        ];

        yield '[source] excludes nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"],
                        "excludes": ["fixtures", "tests"]
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(
                    ['src'],
                    ['fixtures', 'tests'],
                ),
            ]),
        ];

        yield '[source] empty strings' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": [""],
                        "excludes": [""]
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source([], []),
            ]),
        ];

        yield '[source] empty & untrimmed strings' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": [" src ", ""],
                        "excludes": [" fixtures ", ""]
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], ['fixtures']),
            ]),
        ];

        yield '[timeout] nominal' => [
            <<<'JSON'
                {
                    "timeout": 100,
                    "source": {
                        "directories": ["src"]
                    }
                }
                JSON,
            self::createConfig([
                'timeout' => 100,
                'source' => new Source(['src'], []),
            ]),
        ];

        yield '[logs][text] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "text": "text.log"
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => new Logs(
                    'text.log',
                    null,
                    null,
                    null,
                    null,
                    null,
                    null,
                    false,
                    null,
                    null,
                    null,
                    null,
                ),
            ]),
        ];

        yield '[logs][html] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "html": "report.html"
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => new Logs(
                    null,
                    'report.html',
                    null,
                    null,
                    null,
                    null,
                    null,
                    false,
                    null,
                    null,
                    null,
                    null,
                ),
            ]),
        ];

        yield '[logs][summary] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "summary": "summary.log"
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => new Logs(
                    null,
                    null,
                    'summary.log',
                    null,
                    null,
                    null,
                    null,
                    false,
                    null,
                    null,
                    null,
                    null,
                ),
            ]),
        ];

        yield '[logs][json] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "json": "json.log"
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => new Logs(
                    null,
                    null,
                    null,
                    'json.log',
                    null,
                    null,
                    null,
                    false,
                    null,
                    null,
                    null,
                    null,
                ),
            ]),
        ];

        yield '[logs][gitlab] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "gitlab": "gitlab.log"
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => new Logs(
                    null,
                    null,
                    null,
                    null,
                    'gitlab.log',
                    null,
                    null,
                    false,
                    null,
                    null,
                    null,
                    null,
                ),
            ]),
        ];

        yield '[logs][debug] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "debug": "debug.log"
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => new Logs(
                    null,
                    null,
                    null,
                    null,
                    null,
                    'debug.log',
                    null,
                    false,
                    null,
                    null,
                    null,
                    null,
                ),
            ]),
        ];

        yield '[logs][perMutator] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "perMutator": "perMutator.log"
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => new Logs(
                    null,
                    null,
                    null,
                    null,
                    null,
                    null,
                    'perMutator.log',
                    false,
                    null,
                    null,
                    null,
                    null,
                ),
            ]),
        ];

        yield '[logs][stryker] badge' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "stryker": {
                            "badge": "master"
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => new Logs(
                    null,
                    null,
                    null,
                    null,
                    null,
                    null,
                    null,
                    false,
                    StrykerConfig::forBadge('master'),
                    null,
                    null,
                    null,
                ),
            ]),
        ];

        yield '[logs][stryker] report' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "stryker": {
                            "report": "master"
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => new Logs(
                    null,
                    null,
                    null,
                    null,
                    null,
                    null,
                    null,
                    false,
                    StrykerConfig::forFullReport('master'),
                    null,
                    null,
                    null,
                ),
            ]),
        ];

        yield '[logs][stryker] badge regex' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "stryker": {
                            "badge": "/^foo$/"
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => new Logs(
                    null,
                    null,
                    null,
                    null,
                    null,
                    null,
                    null,
                    false,
                    StrykerConfig::forBadge('/^foo$/'),
                    null,
                    null,
                    null,
                ),
            ]),
        ];

        yield '[logs][stryker] report regex' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "stryker": {
                            "report": "/^foo$/"
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => new Logs(
                    null,
                    null,
                    null,
                    null,
                    null,
                    null,
                    null,
                    false,
                    StrykerConfig::forFullReport('/^foo$/'),
                    null,
                    null,
                    null,
                ),
            ]),
        ];

        yield '[logs][summaryJson] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "summaryJson": "summary.json"
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => new Logs(
                    null,
                    null,
                    null,
                    null,
                    null,
                    null,
                    null,
                    false,
                    null,
                    'summary.json',
                    null,
                    null,
                ),
            ]),
        ];

        yield '[logs][svgBadge] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "svgBadge": "badge.svg"
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => new Logs(
                    null,
                    null,
                    null,
                    null,
                    null,
                    null,
                    null,
                    false,
                    null,
                    null,
                    null,
                    new SvgBadgeConfig('badge.svg', PercentageThresholds::create()),
                ),
            ]),
        ];

        yield '[logs] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "text": "text.log",
                        "html": "report.html",
                        "summary": "summary.log",
                        "json": "json.log",
                        "gitlab": "gitlab.log",
                        "debug": "debug.log",
                        "perMutator": "perMutator.log",
                        "github": true,
                        "stryker": {
                            "badge": "master"
                        },
                        "summaryJson": "summary.json",
                        "debugEvents": "debug-events.jsonl",
                        "svgBadge": "badge.svg"
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => new Logs(
                    'text.log',
                    'report.html',
                    'summary.log',
                    'json.log',
                    'gitlab.log',
                    'debug.log',
                    'perMutator.log',
                    true,
                    StrykerConfig::forBadge('master'),
                    'summary.json',
                    'debug-events.jsonl',
                    new SvgBadgeConfig('badge.svg', PercentageThresholds::create()),
                ),
            ]),
        ];

        yield '[logs] empty strings' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "text": "",
                        "summary": "",
                        "debug": "",
                        "debugEvents": "",
                        "perMutator": "",
                        "svgBadge": "",
                        "stryker": {
                            "report": ""
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => Logs::createEmpty(),
            ]),
        ];

        yield '[logs] empty branch match regex' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "text": "",
                        "summary": "",
                        "debug": "",
                        "debugEvents": "",
                        "perMutator": "",
                        "svgBadge": "",
                        "stryker": {
                            "badge": ""
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => Logs::createEmpty(),
            ]),
        ];

        yield '[logs] empty & untrimmed strings' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "logs": {
                        "text": " text.log ",
                        "html": " report.html ",
                        "summary": " summary.log ",
                        "json": " json.log ",
                        "gitlab": " gitlab.log",
                        "debug": " debug.log ",
                        "perMutator": " perMutator.log ",
                        "github": true ,
                        "stryker": {
                            "badge": " master "
                        },
                        "summaryJson": " summary.json ",
                        "debugEvents": " debug-events.jsonl ",
                        "svgBadge": " badge.svg "
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'logs' => new Logs(
                    'text.log',
                    'report.html',
                    'summary.log',
                    'json.log',
                    'gitlab.log',
                    'debug.log',
                    'perMutator.log',
                    true,
                    StrykerConfig::forBadge('master'),
                    'summary.json',
                    'debug-events.jsonl',
                    new SvgBadgeConfig('badge.svg', PercentageThresholds::create()),
                ),
            ]),
        ];

        yield '[tmpDir] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "tmpDir": "custom-tmp"
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'tmpDir' => 'custom-tmp',
            ]),
        ];

        yield '[tmpDir] empty string' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "tmpDir": ""
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'tmpDir' => null,
            ]),
        ];

        yield '[tmpDir] untrimmed string' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "tmpDir": " custom-tmp "
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'tmpDir' => 'custom-tmp',
            ]),
        ];

        yield '[mago] no property' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mago": {}
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mago' => new Mago(null, null),
            ]),
        ];

        yield '[mago][configDir] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mago": {
                        "configDir": "mago.toml"
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mago' => new Mago(
                    'mago.toml',
                    null,
                ),
            ]),
        ];

        yield '[mago][customPath] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mago": {
                        "customPath": "path/to/mago"
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mago' => new Mago(
                    null,
                    'path/to/mago',
                ),
            ]),
        ];

        yield '[debug][logFile] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "debug": {
                        "logFile": "var/processes.jsonl"
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'debugTestFrameworkLogFile' => 'var/processes.jsonl',
            ]),
        ];

        yield '[phpUnit] no property' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "phpUnit": {}
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'phpunit' => new PhpUnit(null, null),
            ]),
        ];

        yield '[phpUnit][configDir] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "phpUnit": {
                        "configDir": "phpunit.xml"
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'phpunit' => new PhpUnit(
                    'phpunit.xml',
                    null,
                ),
            ]),
        ];

        yield '[phpUnit][customPath] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "phpUnit": {
                        "customPath": "bin/phpunit"
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'phpunit' => new PhpUnit(
                    null,
                    'bin/phpunit',
                ),
            ]),
        ];

        yield '[phpUnit] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "phpUnit": {
                        "configDir": "phpunit.xml",
                        "customPath": "bin/phpunit"
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'phpunit' => new PhpUnit(
                    'phpunit.xml',
                    'bin/phpunit',
                ),
            ]),
        ];

        yield '[phpUnit] empty & untrimmed strings' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "phpUnit": {
                        "configDir": "",
                        "customPath": " bin/phpunit "
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'phpunit' => new PhpUnit(
                    null,
                    'bin/phpunit',
                ),
            ]),
        ];

        yield '[ignoreMsiWithNoMutations] is true' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "ignoreMsiWithNoMutations": true
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'ignoreMsiWithNoMutations' => true,
            ]),
        ];

        yield '[ignoreMsiWithNoMutations] is false' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "ignoreMsiWithNoMutations": false
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'ignoreMsiWithNoMutations' => false,
            ]),
        ];

        yield '[minMsi] is float' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "minMsi": 3.14
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'minMsi' => 3.14,
            ]),
        ];

        yield '[minMsi] is int' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "minMsi": 32
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'minMsi' => 32.0,
            ]),
        ];

        yield '[minCoveredMsi] is float' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "minCoveredMsi": 3.14
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'minCoveredMsi' => 3.14,
            ]),
        ];

        yield '[minCoveredMsi] is int' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "minCoveredMsi": 32
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'minCoveredMsi' => 32.0,
            ]),
        ];

        yield '[testFramework] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "testFramework": "phpunit"
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'testFramework' => 'phpunit',
            ]),
        ];

        foreach (TestFrameworkTypes::getTypes() as $testFrameworkType) {
            yield '[testFramework] ' . $testFrameworkType => (static fn (): array => [
                <<<"JSON"
                    {
                        "source": {
                            "directories": ["src"]
                        },
                        "testFramework": "{$testFrameworkType}"
                    }
                    JSON,
                self::createConfig([
                    'source' => new Source(['src'], []),
                    'testFramework' => $testFrameworkType,
                ]),
            ])();
        }

        yield '[bootstrap] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "bootstrap": "src/bootstrap.php"
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'bootstrap' => 'src/bootstrap.php',
            ]),
        ];

        yield '[bootstrap] empty string' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "bootstrap": ""
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'bootstrap' => null,
            ]),
        ];

        yield '[bootstrap] untrimmed string' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "bootstrap": " src/bootstrap.php "
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'bootstrap' => 'src/bootstrap.php',
            ]),
        ];

        yield '[initialTestsPhpOptions] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "initialTestsPhpOptions": "-d zend_extension=xdebug.so"
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'initialTestsPhpOptions' => '-d zend_extension=xdebug.so',
            ]),
        ];

        yield '[initialTestsPhpOptions] empty string' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "initialTestsPhpOptions": ""
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'initialTestsPhpOptions' => null,
            ]),
        ];

        yield '[initialTestsPhpOptions] untrimmed string' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "initialTestsPhpOptions": " -d zend_extension=xdebug.so "
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'initialTestsPhpOptions' => '-d zend_extension=xdebug.so',
            ]),
        ];

        yield '[testFrameworkOptions] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "testFrameworkOptions": "--debug"
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'testFrameworkOptions' => '--debug',
            ]),
        ];

        yield '[testFrameworkOptions] empty string' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "testFrameworkOptions": ""
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'testFrameworkOptions' => null,
            ]),
        ];

        yield '[testFrameworkOptions] untrimmed string' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "testFrameworkOptions": "--debug"
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'testFrameworkOptions' => '--debug',
            ]),
        ];

        yield '[testFrameworkExtraArgs] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "testFrameworkExtraArgs": "tests/FooTest.php --filter=\"a test\""
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'testFrameworkExtraArgs' => 'tests/FooTest.php --filter="a test"',
            ]),
        ];

        yield '[testFrameworkExtraArgs] empty string' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "testFrameworkExtraArgs": ""
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'testFrameworkExtraArgs' => null,
            ]),
        ];

        yield '[mutators][global ignore] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "global-ignore": ["A::B"]
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'global-ignore' => ['A::B'],
                ],
            ]),
        ];

        yield '[mutators][global ignore] empty & untrimmed ignore' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "global-ignore": [" file ", " "]
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'global-ignore' => [' file ', ' '],
                ],
            ]),
        ];

        yield '[mutators][global ignore] empty' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "global-ignore": []
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'global-ignore' => [],
                ],
            ]),
        ];

        yield '[mutators][TrueValue] true' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "TrueValue": true
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'TrueValue' => true,
                ],
            ]),
        ];

        yield '[mutators][TrueValue] false' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "TrueValue": false
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'TrueValue' => false,
                ],
            ]),
        ];

        yield '[mutators][TrueValue] ignore' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "TrueValue": {
                            "ignore": ["fileA", "fileB"]
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'TrueValue' => (object) [
                        'ignore' => [
                            'fileA',
                            'fileB',
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][TrueValue] ignoreSourceCodeByRegex' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "TrueValue": {
                            "ignoreSourceCodeByRegex": [".*test.*"]
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'TrueValue' => (object) [
                        'ignoreSourceCodeByRegex' => [
                            '.*test.*',
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][TrueValue] empty & untrimmed ignore' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "TrueValue": {
                            "ignore": [" file ", ""]
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'TrueValue' => (object) [
                        'ignore' => [
                            ' file ',
                            '',
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][TrueValue] in_array' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "TrueValue": {
                            "settings": {
                                "in_array": false
                            }
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'TrueValue' => (object) [
                        'settings' => (object) [
                            'in_array' => false,
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][TrueValue] array_search' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "TrueValue": {
                            "settings": {
                                "array_search": false
                            }
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'TrueValue' => (object) [
                        'settings' => (object) [
                            'array_search' => false,
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][TrueValue] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "TrueValue": {
                            "ignore": ["fileA"],
                            "settings": {
                                "in_array": false,
                                "array_search": false
                            }
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'TrueValue' => (object) [
                        'ignore' => ['fileA'],
                        'settings' => (object) [
                            'in_array' => false,
                            'array_search' => false,
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][ArrayItemRemoval] true' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "ArrayItemRemoval": true
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'ArrayItemRemoval' => true,
                ],
            ]),
        ];

        yield '[mutators][ArrayItemRemoval] false' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "ArrayItemRemoval": false
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'ArrayItemRemoval' => false,
                ],
            ]),
        ];

        yield '[mutators][ArrayItemRemoval] ignore' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "ArrayItemRemoval": {
                            "ignore": ["fileA", "fileB"]
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'ArrayItemRemoval' => (object) [
                        'ignore' => [
                            'fileA',
                            'fileB',
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][ArrayItemRemoval] ignoreSourceCodeByRegex' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "ArrayItemRemoval": {
                            "ignoreSourceCodeByRegex": [".*test.*"]
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'ArrayItemRemoval' => (object) [
                        'ignoreSourceCodeByRegex' => [
                            '.*test.*',
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][ArrayItemRemoval] empty & untrimmed ignore' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "ArrayItemRemoval": {
                            "ignore": [" file ", ""]
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'ArrayItemRemoval' => (object) [
                        'ignore' => [
                            ' file ',
                            '',
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][ArrayItemRemoval] remove' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "ArrayItemRemoval": {
                            "settings": {
                                "remove": "first"
                            }
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'ArrayItemRemoval' => (object) [
                        'settings' => (object) [
                            'remove' => 'first',
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][ArrayItemRemoval] limit' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "ArrayItemRemoval": {
                            "settings": {
                                "limit": 10
                            }
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'ArrayItemRemoval' => (object) [
                        'settings' => (object) [
                            'limit' => 10,
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][ArrayItemRemoval] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "ArrayItemRemoval": {
                            "ignore": ["file"],
                            "settings": {
                                "remove": "first",
                                "limit": 10
                            }
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'ArrayItemRemoval' => (object) [
                        'ignore' => ['file'],
                        'settings' => (object) [
                            'remove' => 'first',
                            'limit' => 10,
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][BCMath] true' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "BCMath": true
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'BCMath' => true,
                ],
            ]),
        ];

        yield '[mutators][BCMath] false' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "BCMath": false
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'BCMath' => false,
                ],
            ]),
        ];

        yield '[mutators][BCMath] ignore' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "BCMath": {
                            "ignore": ["fileA", "fileB"]
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'BCMath' => (object) [
                        'ignore' => [
                            'fileA',
                            'fileB',
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][BCMath] ignoreSourceCodeByRegex' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "BCMath": {
                            "ignoreSourceCodeByRegex": [".*test.*"]
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'BCMath' => (object) [
                        'ignoreSourceCodeByRegex' => [
                            '.*test.*',
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][BCMath] empty & untrimmed ignore' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "BCMath": {
                            "ignore": [" file ", ""]
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'BCMath' => (object) [
                        'ignore' => [
                            ' file ',
                            '',
                        ],
                    ],
                ],
            ]),
        ];

        $orderedBcMathSettings = [
            'bcadd',
            'bccomp',
            'bcdiv',
            'bcmod',
            'bcmul',
            'bcpow',
            'bcsub',
            'bcsqrt',
            'bcpowmod',
        ];

        foreach ($orderedBcMathSettings as $bcMathSetting) {
            yield '[mutators][BCMath] setting ' . $bcMathSetting => (static fn (): array => [
                <<<JSON
                    {
                        "source": {
                            "directories": ["src"]
                        },
                        "mutators": {
                            "BCMath": {
                                "settings": {
                                    "$bcMathSetting": false
                                }
                            }
                        }
                    }
                    JSON,
                self::createConfig([
                    'source' => new Source(['src'], []),
                    'mutators' => [
                        'BCMath' => (object) [
                            'settings' => (object) [
                                $bcMathSetting => false,
                            ],
                        ],
                    ],
                ]),
            ])();
        }

        yield '[mutators][BCMath] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "BCMath": {
                            "ignore": ["file"],
                            "settings": {
                                "bcadd": false,
                                "bccomp": false,
                                "bcdiv": false,
                                "bcmod": false,
                                "bcmul": false,
                                "bcpow": false,
                                "bcsub": false,
                                "bcsqrt": false,
                                "bcpowmod": false
                            }
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'BCMath' => (object) [
                        'ignore' => ['file'],
                        'settings' => (object) [
                            'bcadd' => false,
                            'bccomp' => false,
                            'bcdiv' => false,
                            'bcmod' => false,
                            'bcmul' => false,
                            'bcpow' => false,
                            'bcsub' => false,
                            'bcsqrt' => false,
                            'bcpowmod' => false,
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][MBString] true' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "MBString": true
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'MBString' => true,
                ],
            ]),
        ];

        yield '[mutators][MBString] false' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "MBString": false
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'MBString' => false,
                ],
            ]),
        ];

        yield '[mutators][MBString] ignore' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "MBString": {
                            "ignore": ["fileA", "fileB"]
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'MBString' => (object) [
                        'ignore' => [
                            'fileA',
                            'fileB',
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][MBString] ignoreSourceCodeByRegex' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "MBString": {
                            "ignoreSourceCodeByRegex": [".*test.*"]
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'MBString' => (object) [
                        'ignoreSourceCodeByRegex' => [
                            '.*test.*',
                        ],
                    ],
                ],
            ]),
        ];

        yield '[mutators][MBString] empty & untrimmed ignore' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "MBString": {
                            "ignore": [" file ", ""]
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'MBString' => (object) [
                        'ignore' => [
                            ' file ',
                            '',
                        ],
                    ],
                ],
            ]),
        ];

        $orderedMBStringSettings = [
            'mb_chr',
            'mb_ord',
            'mb_parse_str',
            'mb_send_mail',
            'mb_strcut',
            'mb_stripos',
            'mb_stristr',
            'mb_strlen',
            'mb_strpos',
            'mb_strrchr',
            'mb_strripos',
            'mb_strrpos',
            'mb_strstr',
            'mb_strtolower',
            'mb_strtoupper',
            'mb_substr_count',
            'mb_substr',
            'mb_convert_case',
        ];

        foreach ($orderedMBStringSettings as $mbStringSetting) {
            yield '[mutators][MBString] setting ' . $mbStringSetting => (static fn (): array => [
                <<<JSON
                    {
                        "source": {
                            "directories": ["src"]
                        },
                        "mutators": {
                            "MBString": {
                                "settings": {
                                    "$mbStringSetting": false
                                }
                            }
                        }
                    }
                    JSON,
                self::createConfig([
                    'source' => new Source(['src'], []),
                    'mutators' => [
                        'MBString' => (object) [
                            'settings' => (object) [
                                $mbStringSetting => false,
                            ],
                        ],
                    ],
                ]),
            ])();
        }

        yield '[mutators][MBString] nominal' => [
            <<<'JSON'
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "MBString": {
                            "ignore": ["file"],
                            "settings": {
                                "mb_chr": false,
                                "mb_ord": false,
                                "mb_parse_str": false,
                                "mb_send_mail": false,
                                "mb_strcut": false,
                                "mb_stripos": false,
                                "mb_stristr": false,
                                "mb_strlen": false,
                                "mb_strpos": false,
                                "mb_strrchr": false,
                                "mb_strripos": false,
                                "mb_strrpos": false,
                                "mb_strstr": false,
                                "mb_strtolower": false,
                                "mb_strtoupper": false,
                                "mb_substr_count": false,
                                "mb_substr": false,
                                "mb_convert_case": false
                            }
                        }
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    'MBString' => (object) [
                        'ignore' => ['file'],
                        'settings' => (object) [
                            'mb_chr' => false,
                            'mb_ord' => false,
                            'mb_parse_str' => false,
                            'mb_send_mail' => false,
                            'mb_strcut' => false,
                            'mb_stripos' => false,
                            'mb_stristr' => false,
                            'mb_strlen' => false,
                            'mb_strpos' => false,
                            'mb_strrchr' => false,
                            'mb_strripos' => false,
                            'mb_strrpos' => false,
                            'mb_strstr' => false,
                            'mb_strtolower' => false,
                            'mb_strtoupper' => false,
                            'mb_substr_count' => false,
                            'mb_substr' => false,
                            'mb_convert_case' => false,
                        ],
                    ],
                ],
            ]),
        ];

        $genericMutatorNamesList = array_keys(array_diff_key(
            ProfileList::ALL_MUTATORS,
            array_fill_keys(
                [
                    'TrueValue',
                    'ArrayItemRemoval',
                    'BCMath',
                    'MBString',
                ],
                null,
            ),
        ));

        foreach ($genericMutatorNamesList as $mutator) {
            yield '[mutators][generic][' . $mutator . '] enabled' => [
                <<<JSON
                    {
                        "source": {
                            "directories": ["src"]
                        },
                        "mutators": {
                            "$mutator": true
                        }
                    }
                    JSON,
                self::createConfig([
                    'source' => new Source(['src'], []),
                    'mutators' => [
                        $mutator => true,
                    ],
                ]),
            ];

            yield '[mutators][generic][' . $mutator . '] disabled' => [
                <<<JSON
                    {
                        "source": {
                            "directories": ["src"]
                        },
                        "mutators": {
                            "$mutator": false
                        }
                    }
                    JSON,
                self::createConfig([
                    'source' => new Source(['src'], []),
                    'mutators' => [
                        $mutator => false,
                    ],
                ]),
            ];

            yield '[mutators][generic][' . $mutator . '] ignore' => [
                <<<JSON
                    {
                        "source": {
                            "directories": ["src"]
                        },
                        "mutators": {
                            "$mutator": {
                                "ignore": ["fileA", "fileB"]
                            }
                        }
                    }
                    JSON,
                self::createConfig([
                    'source' => new Source(['src'], []),
                    'mutators' => [
                        $mutator => (object) [
                            'ignore' => ['fileA', 'fileB'],
                        ],
                    ],
                ]),
            ];

            yield '[mutators][generic][' . $mutator . '] ignore empty & untrimmed' => [
                <<<JSON
                    {
                        "source": {
                            "directories": ["src"]
                        },
                        "mutators": {
                            "$mutator": {
                                "ignore": [" file ", ""]
                            }
                        }
                    }
                    JSON,
                self::createConfig([
                    'source' => new Source(['src'], []),
                    'mutators' => [
                        $mutator => (object) [
                            'ignore' => [
                                ' file ',
                                '',
                            ],
                        ],
                    ],
                ]),
            ];
        }

        foreach (array_keys(ProfileList::ALL_PROFILES) as $profile) {
            yield '[mutators][profile] ' . $profile . ' false' => (static fn (): array => [
                <<<JSON
                    {
                        "source": {
                            "directories": ["src"]
                        },
                        "mutators": {
                            "$profile": false
                        }
                    }
                    JSON,
                self::createConfig([
                    'source' => new Source(['src'], []),
                    'mutators' => [
                        $profile => false,
                    ],
                ]),
            ])();

            yield '[mutators][profile] ' . $profile . ' true' => (static fn (): array => [
                <<<JSON
                    {
                        "source": {
                            "directories": ["src"]
                        },
                        "mutators": {
                            "$profile": true
                        }
                    }
                    JSON,
                self::createConfig([
                    'source' => new Source(['src'], []),
                    'mutators' => [
                        $profile => true,
                    ],
                ]),
            ])();

            yield '[mutators][profile] ' . $profile . ' ignore' => (static fn (): array => [
                <<<JSON
                    {
                        "source": {
                            "directories": ["src"]
                        },
                        "mutators": {
                            "$profile": {
                                "ignore": ["fileA", "fileB"]
                            }
                        }
                    }
                    JSON,
                self::createConfig([
                    'source' => new Source(['src'], []),
                    'mutators' => [
                        $profile => (object) [
                            'ignore' => ['fileA', 'fileB'],
                        ],
                    ],
                ]),
            ])();

            yield '[mutators][profile] ' . $profile . ' ignore empty & untrimmed' => (static fn (): array => [
                <<<JSON
                    {
                        "source": {
                            "directories": ["src"]
                        },
                        "mutators": {
                            "$profile": {
                                "ignore": [" file ", ""]
                            }
                        }
                    }
                    JSON,
                self::createConfig([
                    'source' => new Source(['src'], []),
                    'mutators' => [
                        $profile => (object) [
                            'ignore' => [
                                ' file ',
                                '',
                            ],
                        ],
                    ],
                ]),
            ])();
        }

        yield '[mutators][profile] nominal' => [
            <<<JSON
                {
                    "source": {
                        "directories": ["src"]
                    },
                    "mutators": {
                        "@arithmetic": true,
                        "@boolean": true,
                        "@cast": true,
                        "@conditional_boundary": true,
                        "@conditional_negotiation": true,
                        "@function_signature": true,
                        "@number": true,
                        "@operator": true,
                        "@regex": true,
                        "@removal": true,
                        "@return_value": true,
                        "@sort": true,
                        "@loop": true,
                        "@default": true
                    }
                }
                JSON,
            self::createConfig([
                'source' => new Source(['src'], []),
                'mutators' => [
                    '@arithmetic' => true,
                    '@boolean' => true,
                    '@cast' => true,
                    '@conditional_boundary' => true,
                    '@conditional_negotiation' => true,
                    '@function_signature' => true,
                    '@number' => true,
                    '@operator' => true,
                    '@regex' => true,
                    '@removal' => true,
                    '@return_value' => true,
                    '@sort' => true,
                    '@loop' => true,
                    '@default' => true,
                ],
            ]),
        ];

        yield 'nominal' => [
            <<<'JSON'
                {
                    "timeout": 5,
                    "source": {
                        "directories": ["src", "lib"],
                        "excludes": ["fixtures", "tests"]
                    },
                    "logs": {
                        "text": "text.log",
                        "html": "report.html",
                        "summary": "summary.log",
                        "json": "json.log",
                        "gitlab": "gitlab.log",
                        "debug": "debug.log",
                        "perMutator": "perMutator.log",
                        "github": true,
                        "stryker": {
                            "badge": "master"
                        },
                        "summaryJson": "summary.json",
                        "debugEvents": "debug-events.jsonl",
                        "svgBadge": "badge.svg"
                    },
                    "tmpDir": "custom-tmp",
                    "phpUnit": {
                        "configDir": "phpunit.xml",
                        "customPath": "bin/phpunit"
                    },
                    "testFramework": "phpunit",
                    "bootstrap": "src/bootstrap.php",
                    "initialTestsPhpOptions": "-d zend_extension=xdebug.so",
                    "testFrameworkOptions": "--debug",
                    "mutators": {
                        "TrueValue": {
                            "ignore": ["fileA"],
                            "settings": {
                                "in_array": false,
                                "array_search": false
                            }
                        },
                        "ArrayItemRemoval": {
                            "ignore": ["file"],
                            "settings": {
                                "remove": "first",
                                "limit": 10
                            }
                        },
                        "MBString": {
                            "ignore": ["file"],
                            "settings": {
                                "mb_chr": false,
                                "mb_ord": false,
                                "mb_parse_str": false,
                                "mb_send_mail": false,
                                "mb_strcut": false,
                                "mb_stripos": false,
                                "mb_stristr": false,
                                "mb_strlen": false,
                                "mb_strpos": false,
                                "mb_strrchr": false,
                                "mb_strripos": false,
                                "mb_strrpos": false,
                                "mb_strstr": false,
                                "mb_strtolower": false,
                                "mb_strtoupper": false,
                                "mb_substr_count": false,
                                "mb_substr": false,
                                "mb_convert_case": false
                            }
                        },
                        "BCMath": {
                            "ignore": ["file"],
                            "settings": {
                                "bcadd": false,
                                "bccomp": false,
                                "bcdiv": false,
                                "bcmod": false,
                                "bcmul": false,
                                "bcpow": false,
                                "bcsub": false,
                                "bcsqrt": false,
                                "bcpowmod": false
                            }
                        },
                        "MBString": {
                            "ignore": ["file"],
                            "settings": {
                                "mb_chr": false,
                                "mb_ord": false,
                                "mb_parse_str": false,
                                "mb_send_mail": false,
                                "mb_strcut": false,
                                "mb_stripos": false,
                                "mb_stristr": false,
                                "mb_strlen": false,
                                "mb_strpos": false,
                                "mb_strrchr": false,
                                "mb_strripos": false,
                                "mb_strrpos": false,
                                "mb_strstr": false,
                                "mb_strtolower": false,
                                "mb_strtoupper": false,
                                "mb_substr_count": false,
                                "mb_substr": false,
                                "mb_convert_case": false
                            }
                        },
                        "Assignment": true,
                        "AssignmentEqual": true,
                        "BitwiseAnd": true,
                        "BitwiseNot": true,
                        "BitwiseOr": true,
                        "BitwiseXor": true,
                        "Decrement": true,
                        "DivEqual": true,
                        "Division": true,
                        "Exponentiation": true,
                        "Increment": true,
                        "Minus": true,
                        "MinusEqual": true,
                        "ModEqual": true,
                        "Modulus": true,
                        "MulEqual": true,
                        "Multiplication": true,
                        "Plus": true,
                        "PlusEqual": true,
                        "PowEqual": true,
                        "ShiftLeft": true,
                        "ShiftRight": true,
                        "RoundingFamily": true,
                        "ArrayItem": true,
                        "EqualIdentical": true,
                        "FalseValue": true,
                        "LogicalAnd": true,
                        "LogicalLowerAnd": true,
                        "LogicalLowerOr": true,
                        "LogicalNot": true,
                        "LogicalOr": true,
                        "NotEqualNotIdentical": true,
                        "NotIdenticalNotEqual": true,
                        "Yield_": true,
                        "GreaterThan": true,
                        "GreaterThanOrEqualTo": true,
                        "LessThan": true,
                        "LessThanOrEqualTo": true,
                        "Equal": true,
                        "GreaterThanNegotiation": true,
                        "GreaterThanOrEqualToNegotiation": true,
                        "Identical": true,
                        "LessThanNegotiation": true,
                        "LessThanOrEqualToNegotiation": true,
                        "NotEqual": true,
                        "NotIdentical": true,
                        "PublicVisibility": true,
                        "ProtectedVisibility": true,
                        "DecrementInteger": true,
                        "IncrementInteger": true,
                        "OneZeroFloat": true,
                        "AssignCoalesce": true,
                        "Break_": true,
                        "Continue_": true,
                        "Throw_": true,
                        "Finally_": true,
                        "Coalesce": true,
                        "PregQuote": true,
                        "PregMatchMatches": true,
                        "FunctionCallRemoval": true,
                        "MethodCallRemoval": true,
                        "ArrayOneItem": true,
                        "FloatNegation": true,
                        "FunctionCall": true,
                        "IntegerNegation": true,
                        "NewObject": true,
                        "This": true,
                        "Spaceship": true,
                        "Foreach_": true,
                        "For_": true,
                        "CastArray": true,
                        "CastBool": true,
                        "CastFloat": true,
                        "CastInt": true,
                        "CastObject": true,
                        "CastString": true,
                        "UnwrapArrayChangeKeyCase": true,
                        "UnwrapArrayChunk": true,
                        "UnwrapArrayColumn": true,
                        "UnwrapArrayCombine": true,
                        "UnwrapArrayDiff": true,
                        "UnwrapArrayDiffAssoc": true,
                        "UnwrapArrayDiffKey": true,
                        "UnwrapArrayDiffUassoc": true,
                        "UnwrapArrayDiffUkey": true,
                        "UnwrapArrayFilter": true,
                        "UnwrapArrayFlip": true,
                        "UnwrapArrayIntersect": true,
                        "UnwrapArrayIntersectAssoc": true,
                        "UnwrapArrayIntersectKey": true,
                        "UnwrapArrayIntersectUassoc": true,
                        "UnwrapArrayIntersectUkey": true,
                        "UnwrapArrayKeys": true,
                        "UnwrapArrayMap": true,
                        "UnwrapArrayMerge": true,
                        "UnwrapArrayMergeRecursive": true,
                        "UnwrapArrayPad": true,
                        "UnwrapArrayReduce": true,
                        "UnwrapArrayReplace": true,
                        "UnwrapArrayReplaceRecursive": true,
                        "UnwrapArrayReverse": true,
                        "UnwrapArraySlice": true,
                        "UnwrapArraySplice": true,
                        "UnwrapArrayUdiff": true,
                        "UnwrapArrayUdiffAssoc": true,
                        "UnwrapArrayUdiffUassoc": true,
                        "UnwrapArrayUintersect": true,
                        "UnwrapArrayUintersectAssoc": true,
                        "UnwrapArrayUintersectUassoc": true,
                        "UnwrapArrayUnique": true,
                        "UnwrapArrayValues": true,
                        "UnwrapLcFirst": true,
                        "UnwrapStrRepeat": true,
                        "UnwrapStrToLower": true,
                        "UnwrapStrToUpper": true,
                        "UnwrapTrim": true,
                        "UnwrapUcFirst": true,
                        "UnwrapUcWords": true,
                        "@arithmetic": true,
                        "@boolean": true,
                        "@cast": true,
                        "@conditional_boundary": true,
                        "@conditional_negotiation": true,
                        "@function_signature": true,
                        "@number": true,
                        "@operator": true,
                        "@regex": true,
                        "@removal": true,
                        "@return_value": true,
                        "@sort": true,
                        "@loop": true,
                        "@default": true
                    }
                }
                JSON,
            self::createConfig([
                'timeout' => 5,
                'source' => new Source(
                    ['src', 'lib'],
                    ['fixtures', 'tests'],
                ),
                'logs' => new Logs(
                    'text.log',
                    'report.html',
                    'summary.log',
                    'json.log',
                    'gitlab.log',
                    'debug.log',
                    'perMutator.log',
                    true,
                    StrykerConfig::forBadge('master'),
                    'summary.json',
                    'debug-events.jsonl',
                    new SvgBadgeConfig('badge.svg', PercentageThresholds::create()),
                ),
                'tmpDir' => 'custom-tmp',
                'phpunit' => new PhpUnit(
                    'phpunit.xml',
                    'bin/phpunit',
                ),
                'testFramework' => 'phpunit',
                'bootstrap' => 'src/bootstrap.php',
                'initialTestsPhpOptions' => '-d zend_extension=xdebug.so',
                'testFrameworkOptions' => '--debug',
                'mutators' => [
                    'TrueValue' => (object) [
                        'ignore' => ['fileA'],
                        'settings' => (object) [
                            'in_array' => false,
                            'array_search' => false,
                        ],
                    ],
                    'ArrayItemRemoval' => (object) [
                        'ignore' => ['file'],
                        'settings' => (object) [
                            'remove' => 'first',
                            'limit' => 10,
                        ],
                    ],
                    'MBString' => (object) [
                        'ignore' => ['file'],
                        'settings' => (object) [
                            'mb_chr' => false,
                            'mb_ord' => false,
                            'mb_parse_str' => false,
                            'mb_send_mail' => false,
                            'mb_strcut' => false,
                            'mb_stripos' => false,
                            'mb_stristr' => false,
                            'mb_strlen' => false,
                            'mb_strpos' => false,
                            'mb_strrchr' => false,
                            'mb_strripos' => false,
                            'mb_strrpos' => false,
                            'mb_strstr' => false,
                            'mb_strtolower' => false,
                            'mb_strtoupper' => false,
                            'mb_substr_count' => false,
                            'mb_substr' => false,
                            'mb_convert_case' => false,
                        ],
                    ],
                    'BCMath' => (object) [
                        'ignore' => ['file'],
                        'settings' => (object) [
                            'bcadd' => false,
                            'bccomp' => false,
                            'bcdiv' => false,
                            'bcmod' => false,
                            'bcmul' => false,
                            'bcpow' => false,
                            'bcsub' => false,
                            'bcsqrt' => false,
                            'bcpowmod' => false,
                        ],
                    ],
                    'Assignment' => true,
                    'AssignmentEqual' => true,
                    'BitwiseAnd' => true,
                    'BitwiseNot' => true,
                    'BitwiseOr' => true,
                    'BitwiseXor' => true,
                    'Decrement' => true,
                    'DivEqual' => true,
                    'Division' => true,
                    'Exponentiation' => true,
                    'Increment' => true,
                    'Minus' => true,
                    'MinusEqual' => true,
                    'ModEqual' => true,
                    'Modulus' => true,
                    'MulEqual' => true,
                    'Multiplication' => true,
                    'Plus' => true,
                    'PlusEqual' => true,
                    'PowEqual' => true,
                    'ShiftLeft' => true,
                    'ShiftRight' => true,
                    'RoundingFamily' => true,
                    'ArrayItem' => true,
                    'EqualIdentical' => true,
                    'FalseValue' => true,
                    'LogicalAnd' => true,
                    'LogicalLowerAnd' => true,
                    'LogicalLowerOr' => true,
                    'LogicalNot' => true,
                    'LogicalOr' => true,
                    'NotEqualNotIdentical' => true,
                    'NotIdenticalNotEqual' => true,
                    'Yield_' => true,
                    'GreaterThan' => true,
                    'GreaterThanOrEqualTo' => true,
                    'LessThan' => true,
                    'LessThanOrEqualTo' => true,
                    'Equal' => true,
                    'GreaterThanNegotiation' => true,
                    'GreaterThanOrEqualToNegotiation' => true,
                    'Identical' => true,
                    'LessThanNegotiation' => true,
                    'LessThanOrEqualToNegotiation' => true,
                    'NotEqual' => true,
                    'NotIdentical' => true,
                    'PublicVisibility' => true,
                    'ProtectedVisibility' => true,
                    'DecrementInteger' => true,
                    'IncrementInteger' => true,
                    'OneZeroFloat' => true,
                    'AssignCoalesce' => true,
                    'Break_' => true,
                    'Continue_' => true,
                    'Throw_' => true,
                    'Finally_' => true,
                    'Coalesce' => true,
                    'PregQuote' => true,
                    'PregMatchMatches' => true,
                    'FunctionCallRemoval' => true,
                    'MethodCallRemoval' => true,
                    'ArrayOneItem' => true,
                    'FloatNegation' => true,
                    'FunctionCall' => true,
                    'IntegerNegation' => true,
                    'NewObject' => true,
                    'This' => true,
                    'Spaceship' => true,
                    'Foreach_' => true,
                    'For_' => true,
                    'CastArray' => true,
                    'CastBool' => true,
                    'CastFloat' => true,
                    'CastInt' => true,
                    'CastObject' => true,
                    'CastString' => true,
                    'UnwrapArrayChangeKeyCase' => true,
                    'UnwrapArrayChunk' => true,
                    'UnwrapArrayColumn' => true,
                    'UnwrapArrayCombine' => true,
                    'UnwrapArrayDiff' => true,
                    'UnwrapArrayDiffAssoc' => true,
                    'UnwrapArrayDiffKey' => true,
                    'UnwrapArrayDiffUassoc' => true,
                    'UnwrapArrayDiffUkey' => true,
                    'UnwrapArrayFilter' => true,
                    'UnwrapArrayFlip' => true,
                    'UnwrapArrayIntersect' => true,
                    'UnwrapArrayIntersectAssoc' => true,
                    'UnwrapArrayIntersectKey' => true,
                    'UnwrapArrayIntersectUassoc' => true,
                    'UnwrapArrayIntersectUkey' => true,
                    'UnwrapArrayKeys' => true,
                    'UnwrapArrayMap' => true,
                    'UnwrapArrayMerge' => true,
                    'UnwrapArrayMergeRecursive' => true,
                    'UnwrapArrayPad' => true,
                    'UnwrapArrayReduce' => true,
                    'UnwrapArrayReplace' => true,
                    'UnwrapArrayReplaceRecursive' => true,
                    'UnwrapArrayReverse' => true,
                    'UnwrapArraySlice' => true,
                    'UnwrapArraySplice' => true,
                    'UnwrapArrayUdiff' => true,
                    'UnwrapArrayUdiffAssoc' => true,
                    'UnwrapArrayUdiffUassoc' => true,
                    'UnwrapArrayUintersect' => true,
                    'UnwrapArrayUintersectAssoc' => true,
                    'UnwrapArrayUintersectUassoc' => true,
                    'UnwrapArrayUnique' => true,
                    'UnwrapArrayValues' => true,
                    'UnwrapLcFirst' => true,
                    'UnwrapStrRepeat' => true,
                    'UnwrapStrToLower' => true,
                    'UnwrapStrToUpper' => true,
                    'UnwrapTrim' => true,
                    'UnwrapUcFirst' => true,
                    'UnwrapUcWords' => true,
                    '@arithmetic' => true,
                    '@boolean' => true,
                    '@cast' => true,
                    '@conditional_boundary' => true,
                    '@conditional_negotiation' => true,
                    '@function_signature' => true,
                    '@number' => true,
                    '@operator' => true,
                    '@regex' => true,
                    '@removal' => true,
                    '@return_value' => true,
                    '@sort' => true,
                    '@loop' => true,
                    '@default' => true,
                ],
            ]),
        ];
    }

    /**
     * @param array<string, mixed> $args
     */
    private static function createConfig(array $args): SchemaConfiguration
    {
        $defaultArgs = [
            'path' => '/path/to/config',
            'timeout' => null,
            'source' => new Source([], []),
            'logs' => Logs::createEmpty(),
            'tmpDir' => null,
            'phpunit' => new PhpUnit(null, null),
            'phpStan' => new PhpStan(null, null),
            'mago' => new Mago(null, null),
            'ignoreMsiWithNoMutations' => null,
            'minMsi' => null,
            'minCoveredMsi' => null,
            'timeoutsAsEscaped' => null,
            'maxTimeouts' => null,
            'mutators' => [],
            'testFramework' => null,
            'bootstrap' => null,
            'initialTestsPhpOptions' => null,
            'testFrameworkOptions' => null,
            'testFrameworkExtraArgs' => null,
            'staticAnalysisToolOptions' => null,
            'threadCount' => null,
            'dotsPerRow' => null,
            'staticAnalysisTool' => null,
            'debugTestFrameworkLogFile' => null,
        ];

        $args = array_values(array_merge($defaultArgs, $args));

        return new SchemaConfiguration(...$args);
    }

    private function assertJsonIsSchemaValid(mixed $decodedJson): void
    {
        $validator = new Validator();
        $validationTarget = new class($decodedJson) {
            public function __construct(
                public mixed $value,
            ) {
            }
        };

        $validator->validate($validationTarget->value, (object) ['$ref' => self::SCHEMA_FILE]);

        $normalizedErrors = array_map(
            static fn (array $error): string => sprintf('[%s] %s%s', $error['property'], $error['message'], PHP_EOL),
            $validator->getErrors(),
        );

        $this->assertTrue(
            $validator->isValid(),
            sprintf(
                'Expected the given JSON to be valid but is violating the following rules of'
                . ' the schema: %s- %s',
                PHP_EOL,
                implode('- ', $normalizedErrors),
            ),
        );
    }
}
