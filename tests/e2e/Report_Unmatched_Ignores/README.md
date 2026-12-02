# Report unmatched ignores

Ignores that excluded no mutation during a complete run are listed at the end of the run.

The fixture has one used and one unused entry of each kind:

- `TrueValue.ignore` matches `SourceClass::ignoredByConfig()`; `FalseValue.ignore` names a class
  that does not exist.
- `@infection-ignore FalseValue, TrueValue` is only partly used: `FalseValue` excludes a
  mutation, `TrueValue` has nothing to exclude.
- `@infection-ignore-all` is on a method none of the enabled mutators can mutate.
- `global-ignoreSourceCodeByRegex` matches no mutant diff.
