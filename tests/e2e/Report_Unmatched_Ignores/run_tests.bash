#!/usr/bin/env bash

cd "$(dirname "$0")"

set -eo pipefail

readonly INFECTION="../../../${1}"

# A fixed width keeps the warning block from wrapping the reported lines.
export COLUMNS=300

mkdir -p var

if [ "$DRIVER" = "phpdbg" ]
then
    phpdbg -qrr $INFECTION --no-progress --no-ansi > var/output.txt 2>&1
else
    php $INFECTION --no-progress --no-ansi > var/output.txt 2>&1
fi

grep 'matched no mutations' var/output.txt | sed 's/^ *//; s/ *$//' > var/unmatched-ignores.txt

if [ -n "$GOLDEN" ]; then
    cp -v var/infection.log expected-output.txt
    cp -v var/unmatched-ignores.txt expected-unmatched-ignores.txt
fi

diff -u --ignore-all-space expected-output.txt var/infection.log
diff -u expected-unmatched-ignores.txt var/unmatched-ignores.txt
