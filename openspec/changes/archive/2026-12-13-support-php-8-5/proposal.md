# Proposal

## Why

PHP 8.5 is released. `composer.json` requires `php: ^8.2`, so projects can
already install the extension on 8.5, but nothing proves it works there: CI
tests PHP 8.2 and 8.4 only. PHP 8.5 adds deprecations, for example null as an
array offset, non-canonical casts, `__sleep`/`__wakeup` and
`SplObjectStorage::attach()`. Our test suites fail on any deprecation, so they
show whether the code runs cleanly on 8.5. This change runs them there and
keeps them running in CI.

## What Changes

- Run the unit and functional suites on PHP 8.5 against TYPO3 v14.3 and
  v13.4, and fix any deprecation, notice or warning from the extension's own
  code or tests.
- Record deprecations that come from TYPO3 core or third-party packages in
  `TODO.md`. Do not work around them.
- Add a `PHP 8.5, highest` row to the CI test matrix. Move the static
  analysis job to PHP 8.5 if the tools (php-cs-fixer, Rector, PHPStan) run
  there. Otherwise keep it on 8.4.
- State the supported PHP versions (8.2–8.5) in `README.md`.
- Keep the `php: ^8.2` constraint and Rector's PHP 8.2 level, because 8.2
  stays the lowest supported version.

Nothing is breaking.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

None. The specified behavior stays the same on every PHP version, so the
change opts out of specs (`skip_specs: true`).

## Impact

- `.github/workflows/ci.yml` and `README.md`.
- `Classes/` and `Tests/` change only where the PHP 8.5 run reports a
  deprecation. Read-only checks already found none: all files pass
  `php8.5 -l`, and a grep for the 8.5 deprecated constructs finds no matches.
- `TODO.md` gets an entry for each upstream deprecation found.
