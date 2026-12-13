# Tasks

## 1. Worktrees and constraints

- [x] 1.1 Create worktree `.worktrees/support-typo3-v14` on new branch `task/support-typo3-v14`, and a throwaway copy of its files for v13 (design.md - Verify v13 in a throwaway copy); verify `git worktree list` shows the worktree
- [x] 1.2 Widen `typo3/cms-*` in `require` and `require-dev` to `^13.4 || ^14.3` and `ext_emconf.php` to `13.4.0-14.3.99`; drop `config.lock: false` (design.md - Allow composer.lock); run `composer update -W` in the v14 worktree and `composer update -W --with 'typo3/cms-core:^13.4'` in the v13 copy, plus `npm ci` in both; verify `composer show typo3/cms-core` reports 14.3 and 13.4, and the functional suite fails on v14 as described in design.md - Context (red)

## 2. Package metadata

- [x] 2.1 Add `extra.typo3/cms.version` and `extra.typo3/cms.Package.providesPackages` to `composer.json` (design.md - Metadata); verify the `ext_emconf.php` deprecation is gone from the v14 functional run and `check:composer:normalize` passes

## 3. Workspaces module identifier

- [x] 3.1 Replace `AddConflictsRoute::MODULE`/`ROUTE` with `module()`/`route()` branching on `Typo3Version` and switch every user (`AddConflictsButton`, `LoadPublishSummary`, `OverviewController`, `PublishSummaryController`, `WorkspacesModuleTest`); verify `WorkspacesModuleTest` and `PublishSummaryControllerTest` pass on v14 and v13

## 4. Record edit access

- [x] 4.1 Check record edit access in `ConflictResolver::accessProblem()` through `checkRecordEditAccess()` on v14 and `recordEditAccessInternals()` on v13 (design.md - Check record edit access); verify `ConflictResolverTest` and `ResolveControllerTest` run without deprecation on v14 and pass on v13

## 5. Tests on core internals

- [x] 5.1 Publish the whole workspace in `PublishGuardTest` through the `workspace_dispatch` route target with a version-specific call payload and a batch-size test constant; verify `publishingTheWholeWorkspaceProcessesEveryBatch` passes on v14 and v13
- [x] 5.2 Build `ButtonBar` through `GeneralUtility::makeInstance()` and pass the request to `getButtons()` in `WorkspacesModuleTest`, construct `SanitizerBuilderFactory` without arguments in `FieldPreviewTest`, and assert on the docheader element in `ResolveControllerTest`; verify the tests pass on both versions and `check:php:stan` passes on v14

## 6. CI and documentation

- [x] 6.1 Replace the test matrix in `.github/workflows/ci.yml` with PHP 8.2 lowest, PHP 8.4 highest and PHP 8.4 with `-W --with typo3/cms-core:^13.4`; verify `composer check` passes (it lints the workflow YAML)
- [x] 6.2 State the supported TYPO3 versions (13.4, 14.3; no v12) and that the version must be kept in sync in `composer.json` and `ext_emconf.php` in `README.md`; add a TODO.md entry for a browser check of the workspaces module integration on v14; verify the README renders the new lines

## 7. Integration

- [x] 7.1 In `.worktrees/support-typo3-v14` (v14.3) run `composer check`, `composer test:unit`, `composer test:functional`; refresh the v13 copy and there (v13.4) run all checks except `check:php:stan` and `check:php:rector`, plus both test suites; verify everything passes and the functional test count stays below 250

## Workflow follow-up

- Verify the change against these artifacts, then archive it on `task/support-typo3-v14`.
- Leave `task/support-typo3-v14` unmerged and unpushed for the user to check.
