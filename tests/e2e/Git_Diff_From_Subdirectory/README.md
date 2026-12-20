# Git diff from a project subdirectory

Reproduces https://github.com/infection/infection/issues/3397.

The Git repository contains a PHP project in `server/` and a sibling `frontend/` directory.
The configured sources include both `server/src` and a shared source directory outside the
project at `shared/`.
Infection runs from `server/`, the repository root, and `frontend/`, always with the
configuration file from `server/`. The live Git filter selects both modified files in
each case.

A saved diff contains paths relative to the repository root. From `frontend/`, Infection
finds the diff relative to the configuration in `server/` and selects both files, even
when the reporting root points to `server/`.
