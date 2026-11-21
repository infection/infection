<?php

declare(strict_types=1);

use Composer\XdebugHandler\XdebugHandler;
use Infection\Console\XdebugHandler as InfectionXdebugHandler;
use Infection\Process\Factory\InitialTestsRunProcessFactory;
use Infection\Process\OriginalPhpProcess;
use Psr\Log\NullLogger;

require dirname(__DIR__, 5) . '/vendor/autoload.php';

InfectionXdebugHandler::check(new NullLogger());

echo XdebugHandler::getSkippedVersion() !== '' ? 'Xdebug skipped' : 'Xdebug not skipped', PHP_EOL;

$phpConfiguration = [getenv('PHPRC'), getenv('PHP_INI_SCAN_DIR')];
$process = new OriginalPhpProcess(
    [PHP_BINARY, '-r', $argv[1]],
    env: InitialTestsRunProcessFactory::createEnvironment(false),
);
$process->mustRun();

if ($phpConfiguration !== [getenv('PHPRC'), getenv('PHP_INI_SCAN_DIR')]) {
    throw new RuntimeException('The parent PHP configuration was not restored after starting the child.');
}

echo $process->getOutput();
