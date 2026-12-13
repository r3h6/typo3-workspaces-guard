# Tasks

## 1. Test scripts and paratest

- [x] 1.1 Add `brianium/paratest` to `require-dev` and the scripts `test:unit` (phpunit, `Build/UnitTests.xml`) and `test:functional` (paratest, `Build/FunctionalTests.xml`) with `scripts-descriptions`; verify both scripts pass in DDEV and `test:functional` runs in several processes
- [x] 1.2 Add a "Development" section to `README.md` listing `composer check`, `composer fix`, `composer test:unit` and `composer test:functional`; verify each documented command runs as written
- [x] 1.3 Remove the 2026-12-02 composer-scripts/paratest entry from `TODO.md`

## 2. PHP code style

- [x] 2.1 Add `friendsofphp/php-cs-fixer` and `typo3/coding-standards`, `Build/php-cs-fixer.php` (cache in `.Build/`) and the scripts `check:php:cs` and `fix:php:cs`; verify `check:php:cs` reports the files it would change
- [x] 2.2 Run `fix:php:cs` (the reformat lands in the implementation commit, see design.md - Commits); verify `check:php:cs` passes and `test:unit` and `test:functional` stay green

## 3. PHPStan

- [x] 3.1 Add `phpstan/phpstan`, `phpstan/extension-installer`, `phpstan/phpstan-strict-rules`, `phpstan/phpstan-phpunit`, `saschaegerer/phpstan-typo3`, `Build/phpstan.neon` for `Classes/`, `Configuration/`, `Tests/` and the script `check:php:stan`; run it at level `max` and record the finding count
- [x] 3.2 Choose the level per design.md (fix rather than baseline), fix the findings and set the level in `Build/phpstan.neon`; verify `check:php:stan` passes and both test suites stay green

## 4. Rector

- [x] 4.1 Add `rector/rector` and `ssch/typo3-rector`, `Build/rector.php` with the TYPO3 13 level set and the PHP 8.2 set (no testing-framework or PHPUnit set, see design.md - Tool choices), and the scripts `check:php:rector` (dry run) and `fix:php:rector`; verify the dry run lists its proposed changes
- [x] 4.2 Apply or skip (with a comment saying why) each proposed rule, then run `fix:php:cs`; verify `check:php:rector`, `check:php:cs`, `check:php:stan` and both test suites pass

## 5. Composer and file-format checks

- [x] 5.1 Add `ergebnis/composer-normalize` (allow the plugin) and the scripts `check:composer:normalize` and `fix:composer:normalize`, then normalize `composer.json`; verify `check:composer:normalize` passes
- [x] 5.2 Add `icanhazstring/composer-unused`, `Build/composer-unused.php` and the script `check:composer:unused`; verify it passes, removing or justifying every reported package
- [x] 5.3 Add the script `check:composer:psr` (`dump-autoload --optimize --strict-psr`); verify it passes
- [x] 5.4 Add `symfony/translation` and `Build/lint.php` registering Symfony's XLIFF and YAML lint commands, and the scripts `check:xliff` (`Resources/Private/Language/`) and `check:yaml` (`Configuration/`, `.github/`); verify both pass and that a broken copy of `locallang.xlf` fails `check:xliff`

## 6. JavaScript lint

- [x] 6.1 Add `package.json` with `eslint`, `@eslint/js` and `globals` as dev dependencies, `package-lock.json`, `eslint.config.js` (recommended rules, browser globals, ES modules) and `node_modules/` in `.gitignore`; verify `npx eslint Resources/Public/JavaScript` runs
- [x] 6.2 Add the script `check:js` and fix the reported findings in `Resources/Public/JavaScript/`; verify `check:js` passes and the resolve dialog and merge view still work in the backend (the fixes change no behavior, see design.md - Tool choices)

## 7. Aggregate scripts

- [x] 7.1 Add the scripts `check` (all `check:*`) and `fix` (`fix:composer:normalize`, `fix:php:rector`, `fix:php:cs`); verify `composer check` passes on a clean tree and `composer fix` leaves it unchanged

## 8. GitHub Actions

- [x] 8.1 Add `.github/workflows/ci.yml` per design.md: `static` job (PHP 8.4, Node 24, `composer update`, `npm ci`, `composer check`) and `tests` job (PHP 8.2 `--prefer-lowest`, PHP 8.4 highest; `test:unit`, `test:functional`), Composer cache, `concurrency` cancelling superseded runs; verify `check:yaml` passes on it
- [x] 8.2 Run the lowest-dependency combination locally (`composer update --prefer-lowest` on PHP 8.4 is enough to surface too-low bounds), raise any lower bound in `composer.json` that fails, then restore highest dependencies; verify both test suites pass in both states
- [x] 8.3 Add a CI status badge to `README.md`; verify its URL points at `.github/workflows/ci.yml` of the GitHub repository

## Workflow follow-up

- Verify the CI workflow runs green once the branch is pushed.
- Archive the change after review.
