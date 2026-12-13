# Proposal

## Why

The extension has no automated code quality checks and no CI: style, static
analysis, file-format errors and dependency drift are caught only by review,
and the test suite runs only when someone runs it in DDEV. The
openspec-ship workflow already calls `composer test:*` scripts that do not
exist (see `TODO.md`, 2026-12-02).

## What Changes

- Add composer scripts as the single entry point for all checks, used
  locally, by openspec-ship and by CI: `check:*` (read-only), `fix:*`
  (rewrite), `test:unit`, `test:functional`, and an aggregate `check`.
- Run the functional suite in parallel with paratest.
- Add PHP code style with php-cs-fixer and the TYPO3 coding standards, and
  apply it once to the whole codebase in a separate reformat commit.
- Add PHPStan with strict rules, PHPUnit and TYPO3 extensions; the level is
  set by a trial run, preferring fixed code over a baseline.
- Add Rector with TYPO3 rules (dry run in `check`, applied by `fix`).
- Add composer-normalize, composer-unused and a strict PSR-4 autoload check.
- Lint XLIFF and YAML files.
- Lint the backend JavaScript modules with ESLint (adds a `package.json`).
- Add a GitHub Actions workflow on push to `main` and on pull requests with
  a `static` job (all `check:*` scripts) and a `tests` job running unit and
  functional tests on SQLite for PHP 8.2 with lowest and PHP 8.4 with
  highest dependencies.

Out of scope: TypoScript lint (no TypoScript), PHPMD, Stylelint, coverage
reports or gates, Playwright e2e scenarios in CI, TYPO3 14 in the matrix.

## Capabilities

### New Capabilities

None. This change adds development tooling only and changes no extension
behavior, so it sets `skip_specs: true`.

### Modified Capabilities

None.

## Impact

- `composer.json`: new `require-dev` packages and `scripts`.
- New config files under `Build/` next to the PHPUnit configs; new
  `package.json` and ESLint config for the JavaScript lint.
- `.github/workflows/ci.yml`: new workflow.
- All PHP files: reformatted once by php-cs-fixer, plus whatever PHPStan and
  Rector findings are fixed.
- `TODO.md`: the composer-scripts/paratest entry is resolved.
