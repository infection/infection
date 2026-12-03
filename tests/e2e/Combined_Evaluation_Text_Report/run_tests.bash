#!/usr/bin/env bash

set -euo pipefail

readonly INFECTION="../../../${1}"

mkdir -p var

php "$INFECTION" --no-progress --debug --log-verbosity=all --logger-text=var/combined-output.log

php verify-text-report.php var/combined-output.log
