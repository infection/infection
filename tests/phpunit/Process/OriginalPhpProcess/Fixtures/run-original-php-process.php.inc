<?php

declare(strict_types=1);

use Composer\XdebugHandler\XdebugHandler;
use Infection\Console\XdebugHandler as InfectionXdebugHandler;
use Infection\Process\Factory\InitialTestsRunProcessFactory;
use Infection\Tests\Fixtures\TestFramework\DummyTestFrameworkAdapter;
use Psr\Log\NullLogger;

require dirname(__DIR__, 5) . '/vendor/autoload.php';

InfectionXdebugHandler::check(new NullLogger());

echo XdebugHandler::getSkippedVersion() !== '' ? 'Xdebug skipped' : 'Xdebug not skipped', PHP_EOL;

$adapter = new class($argv[1]) extends DummyTestFrameworkAdapter {
    public function __construct(private readonly string $code)
    {
    }

    #[Override]
    public function getInitialTestRunCommandLine(string $extraOptions, array $phpExtraArgs, bool $skipCoverage): array
    {
        return [PHP_BINARY, '-r', $this->code];
    }
};

$phpConfiguration = [getenv('PHPRC'), getenv('PHP_INI_SCAN_DIR')];
$factory = new InitialTestsRunProcessFactory();

$process = $factory->createProcess(
    $adapter,
    testFrameworkExtraOptions: '',
    phpExtraOptions: [],
    skipCoverage: false,
);
$process->mustRun();

if ($phpConfiguration !== [getenv('PHPRC'), getenv('PHP_INI_SCAN_DIR')]) {
    throw new RuntimeException('The parent PHP configuration was not restored after starting the child.');
}

echo $process->getOutput();
