# Xdebug restart

* Related to https://github.com/infection/infection/issues/3870

## Summary

When Xdebug is loaded with a mode other than `off`, Infection restarts itself
without Xdebug. The initial test run is started with the original PHP
configuration, so it still has Xdebug and needs `XDEBUG_MODE=coverage`.

The scenario is skipped unless the `xdebug` extension is loaded.
