<?php

declare(strict_types=1);

$report = str_replace("\r\n", "\n", file_get_contents($argv[1]));
$sections = preg_split('/(?=^\d+\) [^\n]+ \[M\] [^\n]+ \[ID\] )/m', $report);
$mutantEntries = array_slice($sections, 1);

$duration = '(?:\d+ms|\d+\.\d{2}s)';
$mutantHeading = '/^\d+\) [^\n]+ \[Evaluation wall time\] ' . $duration . '$/m';
$evaluations = sprintf(
    '/^PHPUnit \(%1$s\):\n\$ [^\n]*phpunit[^\n]*\n  PHPUnit.*?^PHPStan \(%1$s\):\n\$ [^\n]*phpstan[^\n]*\n  \{"totals":/ms',
    $duration,
);

if (count($mutantEntries) !== 2) {
    throw new RuntimeException('Expected two mutant entries in the text report.');
}

foreach ($mutantEntries as $entry) {
    if (preg_match($mutantHeading, $entry) !== 1) {
        throw new RuntimeException("Expected an evaluation wall time on the mutant heading.\n" . $entry);
    }

    if (preg_match($evaluations, $entry) !== 1
        || substr_count($entry, "\nPHPUnit (") !== 1
        || substr_count($entry, "\nPHPStan (") !== 1
    ) {
        throw new RuntimeException("Expected timed PHPUnit and PHPStan attempts in this mutant entry:\n" . $entry);
    }
}
