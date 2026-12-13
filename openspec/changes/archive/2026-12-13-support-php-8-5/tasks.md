# Tasks

## 1. Worktrees on PHP 8.5

- [x] 1.1 Create the worktree `.worktrees/support-php-8-5` on a new branch `task/support-php-8-5`, plus a throwaway copy of its files for v13 (design.md - Run 8.5 through the versioned binary in a worktree). In the worktree, run `php8.5 $(which composer) update -W`. In the copy, run `php8.5 $(which composer) update -W --with 'typo3/cms-core:^13.4'`. Verify that `composer show typo3/cms-core` reports 14.3 and 13.4.

## 2. Our code on PHP 8.5

- [x] 2.1 In both trees, run `php8.5 .Build/bin/phpunit -c Build/UnitTests.xml` and `php8.5 .Build/bin/paratest -c Build/FunctionalTests.xml`. Sort every deprecation, notice, warning and failure by source: `Classes/`/`Tests/` or `vendor/`. Verify that the list is complete by checking that every failure in the output is assigned to a source.
- [x] 2.2 Fix each issue raised from `Classes/` or `Tests/` minimally, with one atomic commit per kind of issue. The failing 8.5 run is the red test. Skip this task if 2.1 found none. Verify that both suites pass on PHP 8.5 in both trees and still pass on PHP 8.4.
- [x] 2.3 Add a one-line `TODO.md` entry for each issue raised from `vendor/` (design.md - Upstream deprecations go to `TODO.md`). Do not work around it, and do not weaken `failOnDeprecation`. Skip this task if 2.1 found none. Verify that `TODO.md` names the package and the deprecation.

## 3. CI and documentation

- [x] 3.1 Run `php8.5 $(which composer) check` in the worktree. Add the `php: '8.5'`, `highest` row to the test matrix in `.github/workflows/ci.yml`, unless 2.3 found a vendor issue that blocks it. Move the `static` job and its cache key to PHP 8.5 if the check passes there. Otherwise keep the job on 8.4 and add a `TODO.md` entry (design.md - Only one new CI row). Verify with `composer check:yaml`.
- [x] 3.2 State the supported PHP versions (8.2–8.5) next to the TYPO3 versions in `README.md`. Verify that the README renders the new line.

## 4. Integration

- [x] 4.1 In the worktree (v14.3), run `composer check`, `composer test:unit` and `composer test:functional` on PHP 8.5 and on PHP 8.4. In the v13 copy, run both test suites on PHP 8.5. Verify that everything passes and that the functional test count is still below 250.

## Workflow follow-up

- Verify the change against these artifacts, then archive it on `task/support-php-8-5`.
- Leave `task/support-php-8-5` unmerged and unpushed for the user to check.
