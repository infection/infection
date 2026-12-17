# Memory retained after mutant execution

Run `make benchmark_mutant_execution` with the same PHP version and extensions on
both revisions. Disable Xdebug and PCOV. The benchmark requires a Unix
shell with `printf` support.

The benchmark streams synthetic mutants from `MutantBuilder::withCompleteTestData()`
through one worker in `ParallelProcessRunner`. Each subprocess uses `printf` to
write fixed numbers of bytes to stdout and stderr. Exit code zero classifies the
attempt as escaped, so it triggers a follow-up when one is configured.

The first attempt models a test run and reports only stdout. In rows with
“then”, the second attempt models static analysis and reports both streams.
When both contain output, two newline characters separate them. The benchmark
checks each attempt's reported output, detection status and the number of
attempts and results.

PHPBench runs each scenario three times at each size, with one revolution per
iteration. The benchmark keeps the `ResultsCollector` alive until PHPBench
samples the parent PHP process after each iteration.

- **Final (100)** and **Final (1000)** show mean PHP memory usage with that
  many completed results in the collector.
- **Bytes/mutant** is the difference between the two means in bytes divided
  by 900. This estimates the cost of retaining one more result, including
  its evaluation history, while cancelling fixed startup costs.
- **Peak** is the highest PHP memory usage across both sizes and all iterations.
  It includes temporary allocations during execution and verification.

Compare the 1 KiB stdout cases with and without 8 KiB of stderr. For a test
run, stderr should add no retained output. For a static analysis follow-up,
the report keeps stderr. The 32 KiB case measures a follow-up that produces
only diagnostics.

PHP allocation sizes can exceed the output length. These measurements exclude
child memory and disk space used by temporary files.
