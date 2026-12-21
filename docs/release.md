# Release Process

This document describes how to prepare, build, and verify an Emun production release.

The production archive must be built from a Git tag. Do not build a release from an uncommitted working directory.

## 1. Prepare the release commit

Before tagging a release:

1. Finish the source changes intended for the release.
2. Update the application version in `app/Config/Emun.php`.
3. Update release-related documentation, including the README when needed.
4. Review `composer.json` and `composer.lock` for dependency consistency.
5. Run the complete automated test suite:

   ```bash
   composer test
   ```

6. Review the Git diff and ensure that only intended files are included.
7. Commit all release changes to the release branch.

The version declaration, Git tag, and build-script argument must use the same version. For example, a 0.7.2 release uses:

- Application version: `0.7.2`
- Git tag: `v0.7.2`
- Build argument: `0.7.2`

## 2. Create the release tag

After the release commit is complete, create an annotated tag that points to that commit:

```bash
git tag -a v0.7.2 -m "Release v0.7.2"
```

Check the tag target before building:

```bash
git show --no-patch --decorate v0.7.2
git status --short
```

A release build requires the tag to exist locally. If the tag is not present, fetch it before building. Do not move or reuse a published release tag for a different commit.

## 3. Build the production ZIP

Run the build script from the repository root:

```bash
./build-zip.sh 0.7.2
```

The script chooses its source automatically:

| Situation | Source | Output |
|---|---|---|
| Tag `v0.7.2` exists locally | The tagged commit | `dist/emun-0.7.2.zip` |
| Tag `v0.7.2` does not exist | The working directory (test build) | `dist/emun-0.7.2-dev.zip` |

Force a source with an option:

```bash
./build-zip.sh 0.7.2 --tag            # fail if tag v0.7.2 does not exist
./build-zip.sh 0.7.2 --working-tree   # test build even if the tag exists
```

Only a tag build is a release. A working-tree build is for testing code before it is tagged: it includes uncommitted and untracked files, its name ends in `-dev`, and it must not be published.

The script requires the project directory to be named `emun` and checks for these commands:

- `git`
- `composer`
- `rsync`
- `zip`
- `sha256sum`
- `grep`
- `du`

The build process:

1. Copies production source files into a temporary staging directory: from the tagged commit (exported through a temporary Git index, without touching the working directory) or from the working directory.
2. Checks that `app/Config/Emun.php` declares the requested version. A mismatch fails a tag build and only warns in a working-tree build.
3. Installs Composer production dependencies in that staging directory using `--no-dev`.
4. Removes selected AWS SDK development files.
5. Recreates clean `writable/` runtime directories and safe placeholders.
6. Creates the ZIP archive and tests its integrity with `zip -T`.
7. Writes a SHA-256 checksum.

A tag build uses the tagged source snapshot. Uncommitted, ignored, and untracked local files are not included.

Do not run `composer install --no-dev` in the development working copy as a preparation step. The build script installs production dependencies inside its temporary staging directory, so the development `vendor/` directory is not changed to production-only dependencies.

## 4. Expected build artifacts

For version 0.7.2, the script writes:

```text
dist/
├── emun-0.7.2.zip
└── emun-0.7.2.zip.sha256
```

The ZIP contains one top-level `emun/` directory. The script runs `zip -T` before writing the checksum.

Verify the generated files and checksum:

```bash
ls -lh dist/emun-0.7.2.zip*
cd dist
sha256sum --check emun-0.7.2.zip.sha256
```

Keep the ZIP and checksum together when publishing the release.

## 5. Runtime data and writable directories

The production package contains clean runtime directories under `writable/`:

```text
writable/
├── cache/
├── debugbar/
├── logs/
├── session/
├── uploads/
└── schemas/
```

Only safe directory placeholders are copied. Existing cache, logs, sessions, uploads, and custom metadata schema definitions are not packaged.

For an existing installation, preserve installation-specific data during deployment, especially:

- `writable/schemas/` — custom metadata schema definitions.
- `writable/uploads/` — uploaded repository files and other installation data, according to the configured storage setup.
- `public/uploads/` — public site assets, thumbnails, or other installation-managed uploads.

Do not replace these data directories with the clean directories from a new release archive. Back up the database and installation-specific files before upgrading. Follow [Backup and Restore](backup-restore.md) and [Deployment](deployment.md).

## 6. Release verification checklist

Before publishing a release:

- [ ] Application version matches the release version.
- [ ] All intended changes are committed.
- [ ] The annotated Git tag points to the intended release commit.
- [ ] `composer test` completes successfully.
- [ ] The production build completes successfully.
- [ ] The ZIP integrity check passes.
- [ ] The SHA-256 checksum verifies.
- [ ] The archive contains the expected application files and clean writable directories.
- [ ] Existing installation data is preserved during upgrade.
- [ ] Fresh installation and upgrade smoke tests are completed.
- [ ] Release notes describe user-visible changes and any operational notes.

## 7. v0.7.2 test record

The v0.7.2 test run reported:

| Metric | Result |
|---|---:|
| Tests | 326 passed |
| Assertions | 843 |
| Failures / errors | 0 |
| Classes coverage | 21.78% |
| Methods coverage | 29.47% |
| Lines coverage | 27.53% |

The test suite completed successfully. Coverage percentages describe how much code was exercised by the current suite; they are not a pass/fail result by themselves. Prioritize coverage of security-sensitive and user-facing workflows when extending tests.

This record reflects the test output supplied for the v0.7.2 release preparation. It does not certify that the production ZIP or deployment smoke tests have been run.
