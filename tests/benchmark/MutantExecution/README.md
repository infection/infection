# Mutant Execution Benchmark

Measures how much memory Infection retains for each completed mutant.

The benchmark measures memory in the parent PHP process after all subprocesses
have exited, while Infection still holds each mutant’s result and evaluation
history.

## Commands

```bash
make benchmark_mutant_execution
```

The benchmark requires a Unix shell with `printf` support. When comparing revisions,
use the same PHP version and extensions with Xdebug and PCOV disabled.

## Sources

The benchmark generates synthetic mutants with `MutantBuilder::withCompleteTestData()`.
Each attempt runs `printf` in a subprocess to produce a fixed number of bytes on
stdout and stderr.

[MutantExecutionBench.php](MutantExecutionBench.php) defines the output sizes for
each scenario. The first attempt reports only stdout. Scenarios with “then” in
their name run a second attempt that reports both stdout and stderr.

## Script

[create-main.php](create-main.php) runs the mutants through `ParallelProcessRunner`
with a single worker. It keeps the results in a `ResultsCollector` so PHPBench can
measure memory usage while the evaluation histories are still available.

## Report

PHPBench runs each scenario three times with 100 mutants and three times with
1,000 mutants. It measures memory in the parent PHP process.

- **Final (100)** and **Final (1000)** show mean memory usage after each run.
- **Bytes/mutant** estimates the memory retained per additional mutant by dividing
  the difference between the two means by 900.
- **Peak** shows the highest memory usage across all six runs for the scenario.
