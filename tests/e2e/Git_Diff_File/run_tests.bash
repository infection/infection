#!/usr/bin/env bash

set -eo pipefail

readonly INFECTION="$PWD/../../../${1}"
PHP=$(command -v php)
readonly PHP

# Keep Git from discovering the checkout that contains this fixture.
export GIT_CEILING_DIRECTORIES="${PWD%/*}"

if [ "$DRIVER" = "phpdbg" ]
then
    phpdbg -qrr "$INFECTION" --git-diff-file=changes.diff
else
    php "$INFECTION" --git-diff-file=changes.diff
fi

diff --ignore-all-space expected-output.txt var/infection.log

PATH="$PWD/vendor/bin" "$PHP" "$INFECTION" config:list-sources --git-diff-file=changes.diff \
    | diff -u <(printf 'src/SourceClass.php\n') -

PATH="$PWD/vendor/bin" "$PHP" "$INFECTION" git:changed-lines changes.diff \
    | diff -u <(printf 'src/SourceClass.php: [7,10]\n') -

readonly PROJECT_DIRECTORY="$PWD"
cd tests

for root in .. "$PROJECT_DIRECTORY"; do
    php "$INFECTION" config:list-sources --configuration=../infection.json5 \
        --git-diff-file=changes.diff --git-diff-root="$root" \
        | diff -u <(printf '../src/SourceClass.php\n') -

    php "$INFECTION" git:changed-lines changes.diff --configuration=../infection.json5 --git-diff-root="$root" \
        | diff -u <(printf '../src/SourceClass.php: [7,10]\n') -
done
