# Git diff file

Without a checkout, Infection resolves paths inside `changes.diff` from the working
directory. Only `hello()` overlaps the added lines, so Infection generates one mutation.
Source selection also works when Git is unavailable.

From `tests/`, both relative and absolute values of `--git-diff-root` identify the
project directory. Infection still finds `changes.diff` next to the configuration file.
