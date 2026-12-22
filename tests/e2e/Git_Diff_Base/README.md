# Git diff base references

This PHPUnit 12 project runs Infection with `--git-diff-lines` in an isolated
Git repository with valid and invalid Git base references:

- `HEAD`: after modifying a committed source file, Infection must select its changed lines
  and produce one mutant killed by the tests.
- `missing-base`: at normal verbosity, Infection must fail with the comparison context
  and an explanation that fetching a missing base reference may help.

The same fixture saves the output of `git:diff --base=HEAD --verbose`. The
`git:changed-lines` command must read line 11 from the saved diff, and
`--git-diff-file` must produce the same mutation results as `--git-diff-lines`.
