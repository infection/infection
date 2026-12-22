#!/usr/bin/env bash

set -euo pipefail

readonly INFECTION="../../../${1:-bin/infection}"

mkdir -p var
ln -sfn pkg/child src/link

if [ "${DRIVER:-}" = "phpdbg" ]
then
    phpdbg -qrr "$INFECTION" config:list-sources src/link/../Price.php > var/infection.log
else
    php "$INFECTION" config:list-sources src/link/../Price.php > var/infection.log
fi

diff -u --ignore-all-space expected-output.txt var/infection.log
