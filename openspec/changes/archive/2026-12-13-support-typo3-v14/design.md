# Design

## Context

See proposal.md - Why. A trial install of this tree against TYPO3 14.3.13
(testing-framework 9.7, PHPUnit 13) gives:

- Unit tests green. PHPStan reports findings only in tests.
- Functional tests: 4 of 18 methods fail, and 2 deprecations fail every
  method (`failOnDeprecation`):
  - The workspaces module is `workspaces_publish` in v14; `workspaces_admin`
    is only an alias. `BeforeModuleCreationEvent` fires with the new
    identifier, so the route `workspaces_admin.conflicts` is never added
    (`RouteNotFoundException` in `PublishSummaryController`, failing
    `WorkspacesModuleTest`).
  - `BackendUserAuthentication::recordEditAccessInternals()` is deprecated
    in v14 for `checkRecordEditAccess()`, which v13 does not have
    (`ConflictResolver::accessProblem()`).
  - v14.3 deprecates `ext_emconf.php` unless `composer.json` declares a
    version and `providesPackages`.
  - `MassActionHandler` is gone. v14 publishes a whole workspace through
    `WorkspacesAjaxController` (method `publishEntireWorkspace`), v13
    through `AjaxDispatcher` (action `MassActions`, method
    `publishWorkspace`). Both are the target of the ajax route
    `workspace_dispatch` with a JSON call stack as body, and both batch 30
    records.
  - `ResolveControllerTest` asserts that `module-docheader` is missing.
    v14's import map contains `@typo3/backend/module-docheader.js`, so the
    assertion fails although no docheader is rendered.
- Test-only API changes: the `ButtonBar` constructor takes DI arguments
  and `getButtons()` a request; `SanitizerBuilderFactory` has no
  constructor.
- `publish-summary.js` wraps `sendRemoteRequest()` of
  `@typo3/workspaces/workspaces.js`. v14 keeps that method and still
  reloads the list through `getWorkspaceInfos`, so the script works
  unchanged.

## Goals / Non-Goals

**Goals:**

- One code base, green `composer test:unit` and `test:functional` on
  v13.4 and v14.3, and a green `composer check` on v14.3.
- No deprecations on either version.

**Non-Goals:**

- TYPO3 v12 (see proposal.md).
- Adopting v14-only features, such as the v14 docheader `ComponentFactory`.
- A browser smoke test per version. Verification uses tests and checks
  in one worktree per version.

## Decisions

### Branch on `Typo3Version` for the module identifier

`AddConflictsRoute` replaces its constants `MODULE` and `ROUTE` with
static methods `module()` and `route()`. They return `workspaces_publish`
on v14+ and `workspaces_admin` on v13, plus `.conflicts`. Every current
user of the constants calls the methods instead.

Alternatives considered:
- Resolving the alias through `ModuleRegistry::getModule('workspaces_admin')`.
  Rejected: the registry is being built while `BeforeModuleCreationEvent`
  fires, and the route name must be known there.
- Matching both identifiers in the listener. Rejected: the route name and
  the module check still need the one that is real.

### Check record edit access through the running version's API

`ConflictResolver` gets one private method. On v14+ it calls
`checkRecordEditAccess($table, $row)->isAllowed`; on v13 it calls
`recordEditAccessInternals()`. The branch uses `Typo3Version` rather than
`method_exists()`, because PHPStan with strict rules flags a
`method_exists()` it can decide statically.

This is the one version branch inside `Classes/Domain/`. The service
already talks to `BackendUserAuthentication`. A separate adapter class for
one call would add a layer without isolating anything.

### Metadata in composer.json for v14, ext_emconf.php for v13

Widen the `typo3/cms-*` constraints to `^13.4 || ^14.3` and the `typo3`
and `workspaces` dependencies in `ext_emconf.php` to `13.4.0-14.3.99`.
Add `extra.typo3/cms.version` (`0.1.0`, mirroring `ext_emconf.php`)
and `extra.typo3/cms.Package.providesPackages: {}`. v14 then ignores
`ext_emconf.php`. v13 in classic mode still needs it, so it stays.

The version is duplicated until v13 is dropped; README states this.

### Allow composer.lock

v14's `PackageArtifactBuilder` reads the lock data on every
`post-autoload-dump` and fails with "No lockfile found" under
`config.lock: false`. composer.json drops that setting and `.gitignore`
lists `/composer.lock` instead, so the lock file is written but never
committed.

### Back button without `ButtonBar::makeLinkButton()`

v14 deprecates `ButtonBar::make*Button()` for the v14-only
`ComponentFactory`. `OverviewController` builds its back button with
`GeneralUtility::makeInstance(LinkButton::class)`, which is what both
versions do internally, so no version branch is needed.

### Tests address core through version-neutral entry points

- Whole-workspace publish: the test looks up the target of the ajax route
  `workspace_dispatch` (router name `ajax_workspace_dispatch`) in the
  backend `Router`, gets the controller from
  the container and posts a JSON call. Only the call payload (method
  name, plus action on v13) depends on the version. The batch size of 30
  becomes a test constant, and the test asserts that the workspace holds
  more versions than one batch.
- `ButtonBar` comes from `GeneralUtility::makeInstance()`, and
  `getButtons()` receives `$GLOBALS['TYPO3_REQUEST']`, or an empty
  `ServerRequest` when the test unset it (the "no request" case), because
  v14 requires one. v13 ignores the extra argument. The listeners still
  read the global request.
- The tests that need the module identifier or the route name take them
  from `AddConflictsRoute::module()` and `::route()`, so each assertion
  names the module of the running version.
- `new SanitizerBuilderFactory()` without arguments.
- The docheader assertion checks for the element (`class="module-docheader`),
  not the bare word.

### Static analysis on v14 only

CI's static job resolves the highest dependencies, which is v14. PHPStan
analyses the v13 branches as well, because the deprecated v13 APIs still
exist in v14.

On v13, PHPStan would report the v14 calls as unknown methods, and
Rector's `RemoveExtraParametersRector` would drop the request passed to
`ButtonBar::getButtons()`. Silencing them would take ignores that become
unmatched on v14. So the v13 verification runs the tests and every check
except PHPStan and Rector.

### Verify v13 in a throwaway copy

The v13 verification runs in a copy of the worktree's files in a scratch
directory, not in a second git worktree on a `verify/typo3-v13` branch:
the implementation step may only change files inside its own worktree.
The copy gets `composer update -W --with typo3/cms-core:^13.4` and
`npm ci`; SQLite needs no further setup.

### CI matrix

The test job gets three rows:

| PHP | Dependencies | TYPO3 |
| --- | --- | --- |
| 8.2 | `--prefer-lowest` | 13.4 |
| 8.4 | highest | 14.3 |
| 8.4 | `-W --with typo3/cms-core:^13.4` | latest 13.4 |

Each row carries its composer options as a matrix value
(`composer-options`), which the `composer update` step passes on; the
third row is labelled `typo3-13`. README documents how to run the tests
against 13.4 locally and that PHPStan and Rector run on 14.3 only.

Rector keeps `UP_TO_TYPO3_13`, the lowest supported version, so it never
proposes v14-only APIs.

## Risks / Trade-offs

- [The workspaces module JS changes in a v14 patch release, and the
  summary silently stops showing] → The script already degrades to doing
  nothing when `sendRemoteRequest` is missing. TODO.md notes the missing
  browser check per version.
- [`checkRecordEditAccess()` is `@internal`] → So is the deprecated
  method. The extension already relied on an internal method, and v15
  will need a look either way.
- [The version in composer.json and in ext_emconf.php drift apart] →
  README notes that both must be changed together.
