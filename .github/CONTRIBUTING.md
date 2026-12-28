# How to contribute

Contributions are always welcome. Here are a few guidelines to be aware of:

- Include tests for new behaviours introduced by PRs.
- Fixed bugs MUST be covered by test(s) to avoid regression.
- If you are on Unix-like system, you may run `./setup_environment.sh` to set up `pre-push` git
  hook.
- All code must follow the project coding style standards which can be achieved by running `make cs`
- Before implementing a new big feature, consider creating a new issue on Github. It will save your
  time when the core team is not going to accept it or has good recommendations about how to
  proceed.
- Target `master` branch


## Tests

To run the tests locally, you can run `make test`, or, `make test-docker` to execute the command with [Docker][docker].
Execute `make` to see the available commands. Most commands have a `-docker` variant.

### PhpParser visitor tests

To test `PhpParser` visitors check out [its dedicated documentation][visitor-documentation].


### Mutation-generation integration tests

Use [MutationGenerationIntegrationTest][mutation-generation-test] for regression scenarios
that combine mutation-generation behaviour across services. Each scenario supplies a PHP
snippet, enabled mutators, changed-line ranges, and source-symbol selectors, then asserts
the generated mutations as compact diffs.

Use [EnrichmentTraverseIntegrationTest][enrichment-traverse-test] when you need to inspect
the enriched AST. Both tests use `#[CoversNothing]` so their broader scenarios do not add
to the coverage used to select tests for mutant evaluation. These tests are expensive and
do not replace focused tests of each service's essential behaviour.


### End-to-end tests

Infection contains a few end-to-end tests that can be executed. Some of those are self-contained, in which
case they can be executed by PHPUnit, and others cannot.

The end-to-end tests can be found in `tests/e2e`. They can be executed with:

```shell
make test-e2e
```

#### Standard E2E tests

The standard end-to-end tests are self-contained and can be executed by PHPUnit:

```shell
make test-e2e-phpunit
```

The list can be found as follows:

```shell
vendor/bin/phpunit --group=e2e --list-tests
```

#### Non-standard E2E tests

Some end-to-end tests are called "non-standard" as in they have their own script. They can be executed with:

```shell
./tests/e2e_tests <infection-executable> [<e2e-test-name>]

# <infection-executable>: defaults to bin/infection, or use dist/infection.phar
# [<e2e-test>]: optional grep pattern to filter tests, e.g. Adapter_Installer. The
#  list of tests available can be found in tests/e2e.
```

### Anatomy of an E2E test

Each directory in `tests/e2e` is an end-to-end test scenario.

By default, it is structured as follows:

- `README.md`: a more detailed description of the scenario or of why
  this scenario exists.
- `expected-output.txt`: the expected output from the test process.
- `var/infection.log` or `infection.log` (not committed): the actual output from
  the test process. The former is the recommendation, but not all tests were updated.
- `run_tests.bash` (optional): the script to use to execute the test. If none
  is provided, then the default `tests/e2e/standard_script.bash` one is used.
  Note that using a custom test script means the structure of the test may
  also change.

If  `tests/e2e/standard_script.bash` is used, then:

- The process exiting with a non `0` exit code is treated as failed. The output
  will be logged in both the console and `tests/e2e/error.log`.
- It will execute the given infection executable in the test directory and then
  use `diff` to compare the expected and actual outputs.


### How to add an E2E test

A basic helper script is available:

```shell
./tests/add_new_e2e
```


## Benchmarks

Read the [Benchmark documentation].


## Choosing a tool to enforce a coding convention

When adding a coding convention to `make autoreview`, first check whether an existing
rule covers it. If the tool can safely apply the same fix every time, use an automatic
fixer. For example, PHP-CS-Fixer can sort imports without changing what the code does.

If the tool can detect a violation but cannot safely choose a fix, use a rule that
points to the offending code and explains what to change.

For example, Infection uses an injected clock so tests can control time. For a direct
call to `usleep()` in `src/`, [PHPStan](../tests/Architecture/PHPStan/Rules/DirectTimeFunctionRule.php)
reports `Inject a clock instead of using usleep().`.

| Tool                                 | When to use it                                                                                                 | Example in Infection                                                                                                                  | Check               |
|--------------------------------------|----------------------------------------------------------------------------------------------------------------|---------------------------------------------------------------------------------------------------------------------------------------|---------------------|
| [PHP-CS-Fixer](../.php-cs-fixer.php) | A style fix can be made from PHP tokens alone.                                                                 | Sort `use` statements.                                                                                                                | `make cs-check`     |
| [Rector](../rector.php)              | A safe rewrite depends on the structure or types of expressions.                                               | Replace `count($items) === 0` with `$items === []` when `$items` is known to be an array. A `Countable` object still needs `count()`. | `make rector-check` |
| [Mago](../mago.toml)                 | A built-in analyser check covers the convention.                                                               | Report a missing `@throws` tag for a checked exception.                                                                               | `make mago`         |
| [PHPStan](../devTools/phpstan.neon)  | An existing extension fits, or a custom check needs the type or context of a specific expression or statement. | Flag direct calls to `usleep()` in production code.                                                                                   | `make phpstan`      |
| [PHPat](../tests/Architecture/PHPat) | The rule describes a group of classes, their properties or their dependencies.                                 | Prevent production classes from depending on tests or benchmarks.                                                                     | `make phpstan`      |


<br />
<hr />

« [Go back to the readme][readme] »


[Benchmark documentation]: ../doc/benchmarking.md
[docker]: https://www.docker.com/get-docker
[enrichment-traverse-test]: ../tests/phpunit/PhpParser/Visitor/EnrichmentTraverse/EnrichmentTraverseIntegrationTest.php
[mutation-generation-test]: ../tests/phpunit/Mutation/MutationGenerationIntegrationTest.php
[readme]: /README.md
[visitor-documentation]: ../tests/phpunit/PhpParser/Visitor/README.md
