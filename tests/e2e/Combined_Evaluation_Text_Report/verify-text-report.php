<?php

declare(strict_types=1);

$report = str_replace("\r\n", "\n", file_get_contents($argv[1]));
$sections = preg_split('/(?=^\d+\) [^\n]+ \[M\] [^\n]+ \[ID\] )/m', $report);
$mutantEntries = array_slice($sections, 1);

$evaluations = '/^PHPUnit:\n\$ [^\n]*phpunit[^\n]*\n  PHPUnit.*?^PHPStan:\n\$ [^\n]*phpstan[^\n]*\n  \{"totals":/ms';

if (count($mutantEntries) !== 2) {
    throw new RuntimeException('Expected two mutant entries in the text report.');
}

foreach ($mutantEntries as $entry) {
    if (preg_match($evaluations, $entry) !== 1
        || substr_count($entry, "\nPHPUnit:\n") !== 1
        || substr_count($entry, "\nPHPStan:\n") !== 1
    ) {
        throw new RuntimeException("Expected one PHPUnit command and output followed by one PHPStan command and output in this mutant entry:\n" . $entry);
    }
}
