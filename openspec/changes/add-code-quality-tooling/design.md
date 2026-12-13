# Design

## Context

See proposal.md - Why. Current state that shapes the approach:

- Development runs inside the DDEV web container (PHP 8.4, Node 24); tools
  are called directly, binaries live in `.Build/bin`.
- `Build/` holds `UnitTests.xml` and `FunctionalTests.xml`. The functional
  suite already runs on `pdo_sqlite`, so it needs no database server.
- `composer.json` sets `"lock": false`: every install resolves dependencies
  fresh, so the declared ranges (`php ^8.2`, `typo3/cms-* ^13.4`) are the
  only contract.
- Backend JavaScript is six native ES modules under
  `Resources/Public/JavaScript/`, loaded through the TYPO3 import map
  (`@r3h6/workspaces-guard/`, `@typo3/*`); there is no build step.
- The reference setup in TYPO3BestPractices/tea uses the same tools but
  wraps them in a Docker-based `runTests.sh` for a multi-database,
  multi-core matrix.

## Goals / Non-Goals

**Goals:**

- One command per check, identical in DDEV, in openspec-ship and in CI.
- A green `composer check` on `main` after this change, without a PHPStan
  baseline unless the trial run makes fixing everything unreasonable.
- CI that proves the declared PHP and dependency ranges.

**Non-Goals:**

- No `runTests.sh` or Docker orchestration.
- No database other than SQLite in tests.
- No pre-commit hooks; developers run `composer fix` themselves.
- No CSS lint, no coverage collection.

## Decisions

### Composer scripts are the only entry point

All tools are invoked through composer scripts; CI and openspec-ship call
scripts, never binaries. Naming follows tea so it reads familiar:

| Script | Runs |
|---|---|
| `check` | every `check:*` script below |
| `check:php:cs` | php-cs-fixer `--dry-run --diff` |
| `check:php:stan` | phpstan analyse |
| `check:php:rector` | rector `--dry-run` |
| `check:composer:normalize` | composer normalize `--dry-run` |
| `check:composer:unused` | composer-unused |
| `check:composer:psr` | `composer dump-autoload --optimize --strict-psr` |
| `check:xliff` | Symfony `lint:xliff` over `Resources/Private/Language/` |
| `check:yaml` | Symfony `lint:yaml` over `Configuration/` and `.github/` |
| `check:js` | `npm ci` (if needed) and `eslint` |
| `fix` | `fix:composer:normalize`, `fix:php:rector`, `fix:php:cs` in that order |
| `test:unit` | phpunit `-c Build/UnitTests.xml` |
| `test:functional` | paratest `-c Build/FunctionalTests.xml` |

`fix` runs Rector before php-cs-fixer so the style pass formats Rector's
output.

Alternative: tea's `runTests.sh` with Docker images per PHP version.
Rejected: DDEV already provides the environment locally, CI provides it
via `setup-php`, and a second orchestration layer would have to be kept in
sync with both.

### Tool configs live in `Build/`, flat

`Build/php-cs-fixer.php`, `Build/phpstan.neon`, `Build/rector.php`,
`Build/composer-unused.php`, next to the PHPUnit XMLs. Caches go to
`.Build/` (already ignored). ESLint is the exception: `package.json` and
`eslint.config.js` sit in the root, where npm and ESLint expect them;
`node_modules/` is added to `.gitignore`.

Alternative: tea's `Build/<tool>/` sub-directories. Rejected: one or two
files per tool do not need a directory each.

### Tool choices

- **php-cs-fixer** with `typo3/coding-standards`' config as the base, no
  local rule overrides at first.
- **PHPStan** with `phpstan/phpstan-strict-rules`,
  `phpstan/phpstan-phpunit`, `saschaegerer/phpstan-typo3` and
  `phpstan/extension-installer`, analysing `Classes/`, `Configuration/`
  and `Tests/`.
- **Rector** with `ssch/typo3-rector`'s TYPO3 13 level set and the PHP 8.2
  level set. The PHP level set is capped at 8.2 so Rector never produces
  code that the lowest supported PHP cannot run. `ssch/typo3-rector` 3 has
  no testing-framework set, and Rector's PHPUnit version sets are only
  offered composer-based, keyed to the installed (highest) PHPUnit, which
  could produce code PHPUnit 11 at lowest dependencies cannot run; so no
  PHPUnit or testing-framework set is configured.
- Rector scans `Build/`, `Classes/`, `Configuration/`, `Tests/`, `ext_emconf.php`
  and `ext_localconf.php`.
- **ergebnis/composer-normalize**, **icanhazstring/composer-unused**.
- **XLIFF/YAML**: Symfony's `XliffLintCommand` and `YamlLintCommand`,
  registered in a small console script `Build/lint.php`.
  `symfony/console` and `symfony/yaml` come with TYPO3 core;
  `symfony/translation` is added as a dev dependency.
- **ESLint** (flat config, `@eslint/js` recommended, browser globals,
  `sourceType: module`). `@typo3/*` imports are resolved by the browser
  import map, so import-resolution rules stay off. The browser globals come
  from the `globals` package (a third dev dependency); the backend's
  `TYPO3` object is declared as a read-only global. The deliberate control
  character range in `merge-view.js`'s URL scheme check keeps an inline
  `no-control-regex` exception, so the module's behavior is unchanged.
- **brianium/paratest** for the functional suite. Each process gets its
  own SQLite test instance through the testing framework, so no extra
  isolation work is expected.

### PHPStan level from a trial run

Run PHPStan at `max` once. If the findings are a manageable number, fix
them and keep `max`. Otherwise step down until the rest is fixable in this
change, and record the chosen level in `Build/phpstan.neon`. A baseline is
the last resort, because the project keeps no legacy carry-over.

Trial run result (strict rules on): `max` 353 findings, 8: 140, 7: 87,
6: 64, 5: 27. Most findings above 6 are `mixed` values read from database
rows and TCA arrays. Level 6 is chosen and all its findings are fixed; no
baseline. Two settings in `Build/phpstan.neon`:

- strict rules' `disallowedShortTernary` is off: `$a ?: $b` is the
  idiomatic fallback on empty values (live uid from `t3ver_oid` or `uid`,
  empty session data) and rewriting it only adds noise.
- `phpstan-typo3`'s request attribute mapping declares `route` as
  `Route|null`, so `getAttribute('route')` is typed.

### Composer and lint details

- `check:composer:psr` runs `dump-autoload --optimize --strict-psr
  --dry-run`: without `--dry-run` the TYPO3 composer plugin regenerates
  its package artifact, which needs a lock file that `"lock": false`
  never writes.
- `Build/composer-unused.php` adds `ext_emconf.php`, `ext_localconf.php`
  and the PHP files under `Configuration/` to the scan, as TYPO3 loads them
  outside the PSR-4 path. No package is reported unused.
- `test:functional` lets paratest pick the process count (the CPU count).
- Lower bounds raised for PHP 8.2 with `--prefer-lowest`:
  `brianium/paratest` `^7.8.5` (the last 7.x for PHP 8.2; earlier
  releases fail with the PHPUnit 11.5 that Composer's advisory blocking
  resolves), `typo3/testing-framework` `^9.0.1` (9.0.0 breaks class
  loading in functional tests), `symfony/translation` `^7.2 || ^8.0` and
  `icanhazstring/composer-unused` `^0.8.11 || ^0.9` (8.x and 0.9 need
  PHP 8.4 and 8.3).

### Commits

The steps below are the implementation order. The openspec-ship workflow
commits each change step as one commit, so the reformat lands together
with the tooling in "Implement add-code-quality-tooling" instead of a
separate commit; php-cs-fixer changed only five files (import order and
one union-type catch), so it stays reviewable there.

```mermaid
flowchart LR
    A[composer scripts<br/>+ paratest] --> B[php-cs-fixer config]
    B --> C[reformat all PHP<br/>separate TASK commit]
    C --> D[PHPStan config<br/>+ fixes]
    D --> E[Rector config<br/>+ applied rules]
    E --> F[composer / xliff /<br/>yaml checks]
    F --> G[ESLint + fixes]
    G --> H[GitHub Actions]
```

### CI: plain GitHub Actions calling the scripts

```mermaid
flowchart TB
    T[push to main / pull_request] --> S[static<br/>PHP 8.4, Node 24]
    T --> M[tests matrix]
    S --> S1[composer install] --> S2[npm ci] --> S3[composer check]
    M --> L[PHP 8.2<br/>composer update --prefer-lowest]
    M --> H[PHP 8.4<br/>composer update]
    L --> R1[composer test:unit<br/>composer test:functional]
    H --> R2[composer test:unit<br/>composer test:functional]
```

- `shivammathur/setup-php` with `pdo_sqlite`, `intl`, `zip`; Composer
  cache keyed by PHP version and dependency mode (no lock file exists, so
  the key includes `composer.json`'s hash).
- Both jobs run `composer update` instead of `install`, since there is no
  lock file.
- `concurrency` cancels superseded runs on the same ref.
- The workflow's actions are pinned to major versions; the static job
  caches npm through `actions/setup-node`.

Alternative: the full 3 x 2 PHP/dependency matrix. Rejected for now: the
extension has no version-specific code paths, so the two corners cover
the declared ranges at a third of the cost.

## Risks / Trade-offs

- [Reformat touches every PHP file and conflicts with open worktrees in
  `.worktrees/`] → Land the reformat as its own commit; rebasing branches
  onto it and running `composer fix` resolves the conflicts mechanically.
- [`--prefer-lowest` resolves a TYPO3 13.4.x or testing-framework release
  that the code or tests do not actually support] → That is the point of
  the job; raise the lower bound in `composer.json` in this change if it
  fails.
- [paratest and the testing framework's per-test instance setup clash on
  shared paths under `.Build/`] → Verified by running `test:functional`
  locally before the CI task; fall back to plain phpunit for the
  functional script if it cannot be made stable.
- [Strict PHPStan rules or Rector sets produce churn that hides real
  changes] → Fixes go into the tool's own commit, separate from behavior
  work; rules that only produce noise are disabled with a comment saying
  why.
- [`npm ci` adds Node to the static job and a `package-lock.json` to the
  repo] → Accepted; the lock file keeps ESLint reproducible.
- [The workflow is not verified on GitHub before the branch is pushed;
  the openspec-ship workflow does not push] → The lowest and highest
  combinations were run locally with PHP 8.2 and 8.4; the first push
  shows the workflow's status in the README badge.
