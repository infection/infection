# Releasing

The [Release workflow](../.github/workflows/release.yaml) builds and signs the PHAR
and attaches both files to a draft. Publishing the draft creates the tag on GitHub.
Packagist picks it up then. Once published, the tag and assets are immutable.

1. Open **Actions → Release → Run workflow**. Select the release branch under
   **Use workflow from**. For example, to release `0.35.17`, select `0.35`.
2. Enter the full version without a `v` prefix and click **Run workflow**.
   A suffix such as `-rc.1` marks the release as a pre-release.
3. When the run succeeds, open the draft under **Releases**. Review the generated
   notes and edit them as needed. Verify the version, target commit, pre-release
   status and both assets (`infection.phar` and `infection.phar.asc`).
4. Click **Publish release**. The tag points to the commit used by the workflow,
   even if the branch has advanced.

The workflow refuses to overwrite an existing tag, release or draft. If a run fails,
check for a partial draft before retrying. To rebuild an unpublished release, save
any custom notes, discard the draft and run the workflow again. If a published
release needs a fix, use a new version.
