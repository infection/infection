# Source path through a symlink

`src/link` is a symlink to `src/pkg/child`. The filesystem resolves `src/link/../Price.php`
to `src/pkg/Price.php`, because the parent of a symlink is the parent of its target.
Canonicalization would instead select `src/Price.php`, which is a different file.

The script creates the symlink, because Git for Windows checks out a symlink as a text file
by default.
