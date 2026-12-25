# Continuous integration

GitHub Actions runs `.github/workflows/ci.yml` on pull requests, pushes to `main`, and manual dispatch. All jobs have read-only repository permissions and time limits; superseded runs are cancelled. The `ci-required` job fails if any dependency fails, is cancelled or is skipped. Configure branch rules to require this check after its first successful run.

Runtime PHP syntax is checked on PHP 8.4 and 8.5. Both JavaScript assets and block metadata are checked. On PHP 8.4, CI validates the committed Composer graph, installs it, audits all locked dependencies, and runs `composer check` (PHPStan with 2 GB memory and PHPUnit).

Unit tests use WordPress doubles and do not prove real EventON/database behavior.

`.github/workflows/release-checks.yml` runs on the same events. It runs the release guard tests, checks that the plugin header, version constant and `readme.txt` stable tag agree, builds the zip with `build.sh` and inspects it. On a PR labelled `release` it also requires `release-notes/<version>.md`.

`.github/workflows/release.yml` publishes when a PR labelled `release` merges into `main`: it reruns both workflows above on the merge commit, then tags `v<version>` and attaches the exact zip CI built, with its SHA-256 checksum. Only its publishing job can write to the repository. No other merge publishes a package. The procedure is in `CLAUDE.md` under "Releasing".
