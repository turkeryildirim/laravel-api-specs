# Conventional Commits, SemVer & GitHub Actions

## Package Versioning & Conventional Commits

[`composer.json`](../composer.json) intentionally omits a `"version"` field per Packagist conventions; package versions are derived from `vX.Y.Z` git tags created during automated releases. There is no `scripts/bump-version.php` script—SemVer calculation and `CHANGELOG.md` updates run inline inside [`.github/workflows/release.yml`](../.github/workflows/release.yml).

The inline PHP step inspects commits since the latest `v*` tag (`git tag -l "v*" --sort=-v:refname`, defaulting the base version to `0.0.0` when no tag exists) using `git log <range> --pretty=format:"%s%n%b"`:

| Commit Signal | SemVer Bump | Version Transition |
|---|---|---|
| Any line matching `/^[a-z]+(\([^)]+\))?!:/i` or `/BREAKING CHANGE:/i` | `MAJOR` | `(major + 1).0.0` |
| Any line matching `/^feat(\([^)]+\))?:/i` (without a breaking change) | `MINOR` | `major.(minor + 1).0` |
| Any other commit (`fix:`, `chore:`, `docs:`, `refactor:`, `test:`, etc.) or empty commit list | `PATCH` | `major.minor.(patch + 1)` |

---

## CI Matrix Verification (`.github/workflows/ci.yml`)

[`.github/workflows/ci.yml`](../.github/workflows/ci.yml) runs when a pull request targeting `main` is opened, reopened, or updated with new commits.

- **Matrix (`fail-fast: false`, `ubuntu-latest`)**:
  - PHP: `'8.2'`, `'8.3'`, `'8.4'`, `'8.5'`
  - Laravel: `'11.*'`, `'12.*'`, `'13.*'`
  - Excluded pairs: PHP `'8.2'` with Laravel `'12.*'`, and PHP `'8.2'` with Laravel `'13.*'`
- **Job Steps**:
  1. `actions/checkout@v4`
  2. `shivammathur/setup-php@v2` with `extensions: json, mbstring` and `coverage: none`
  3. `composer validate --strict`
  4. `composer require "laravel/framework:${{ matrix.laravel }}" --no-interaction --no-update` followed by `composer update --prefer-dist --no-interaction --no-progress`
  5. `composer phpcs`
  6. `composer phpstan`
  7. `composer test -- --no-coverage`

---

## Automated Release & `dev` Sync (`.github/workflows/release.yml`)

[`.github/workflows/release.yml`](../.github/workflows/release.yml) runs on `push` to `main` with `permissions: contents: write`, skipping when `github.event.head_commit.message` contains `'[skip ci]'`:

1. Checks out full git history (`actions/checkout@v4` with `fetch-depth: 0`) and sets up PHP `'8.4'` (`json`, `mbstring`, `coverage: none`).
2. Installs dependencies (`composer install --prefer-dist --no-interaction --no-progress`).
3. Runs verification checks (`composer validate --strict`, `composer phpcs`, `composer phpstan`, `composer test -- --no-coverage`).
4. Runs an inline PHP script (`id: release`) that calculates the next SemVer (`version`, `tag_name=vX.Y.Z`, `bump_type`), prepends a `## [vX.Y.Z] - YYYY-MM-DD` section of commit subjects to `CHANGELOG.md` (initializing `# Changelog` if missing), and writes outputs to `GITHUB_OUTPUT`.
5. Stages `CHANGELOG.md` and, if changed, commits as `github-actions[bot]` with `chore(release): prepare <tag_name> [skip ci]`, runs `git pull origin main --rebase || true`, and pushes to `main`.
6. Publishes the GitHub Release and creates the `vX.Y.Z` tag via `softprops/action-gh-release@v2` (`tag_name`, `name`, `draft: false`, `prerelease: false`, `generate_release_notes: true`).
7. Fetches `origin dev` (if present), checks out `dev`, merges `main` with `chore(release): sync <tag_name> to dev [skip ci]`, and pushes `dev` (aborting the merge with a warning on conflicts).
