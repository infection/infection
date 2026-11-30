#!/usr/bin/env bash

set -e

cd "$(dirname "$0")"

if ! php --ri xdebug > /dev/null 2>&1
then
    echo "Skipping test: the xdebug extension is not loaded"
    exit 0
fi

readonly INFECTION=../../../${1}

set -eo pipefail

# Any mode other than "off" makes Infection restart without Xdebug, so the
# initial test run has to get XDEBUG_MODE=coverage from Infection.
php -d xdebug.mode=develop $INFECTION

if [ -n "$GOLDEN" ]; then
    cp -v infection.log expected-output.txt
fi

diff -u --ignore-all-space expected-output.txt infection.log
