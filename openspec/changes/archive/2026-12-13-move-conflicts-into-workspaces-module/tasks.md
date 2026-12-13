# Tasks

## 1. Limit the list to the current workspace

- [x] 1.1 Change `ConflictingVersionsTest::listsBlockedVersionsTheUserMaySee` first (red): with versions in workspaces 1 and 2, a user in workspace 1 gets only `1:tt_content:10`, a user in workspace 2 only `2:tt_content:11`, and a user in live gets nothing; keep the table and page access assertions, run them in the user's current workspace. Verify the test fails.
- [x] 1.2 Restrict `ConflictingVersions::findFor()` to `$user->workspace` (empty in live, and empty when the user has no access to that workspace); verify `ConflictingVersionsTest` passes.

## 2. Conflicts view as a route of the workspaces module

- [x] 2.1 Add a functional test class for the workspaces module integration (`Tests/Functional/Backend/WorkspacesModuleTest.php`, core extension `workspaces` loaded) with one scenario method: the router has the route `workspaces_admin.conflicts` with the module `workspaces_admin` in its options, the module registry has no `web_workspacesguard`, and dispatching the route in workspace 1 with `id=1` lists only the version of workspace 1 and renders a back link to `workspaces_admin` with `id=1`. Verify it fails.
- [x] 2.2 Add a `BeforeModuleCreationEvent` listener in `Classes/EventListener/` that adds the route `conflicts` (target `OverviewController::handleRequest`) to `workspaces_admin`; verify the route assertions pass.
- [x] 2.3 Add the back button (core `LinkButton`, icon `actions-view-go-back`, to `workspaces_admin` with the received `id`) to `OverviewController` and drop the `<h1>` module title from `Overview.html` in favour of a view heading label; verify the rendering assertions pass.
- [x] 2.4 **BREAKING** Remove `Configuration/Backend/Modules.php`, `locallang_mod.xlf` and the `workspacesguard-module` icon from `Configuration/Icons.php`; move labels still used by the view into `locallang.xlf`; verify the registry assertion passes and `grep -rn "web_workspacesguard\|workspacesguard-module\|locallang_mod" Classes Configuration Resources` finds nothing.

## 3. Conflicts button with count in the workspaces module

- [x] 3.1 Add a unit test for a badge button class (`Classes/Backend/Button/` or similar, implementing `ButtonInterface`): `render()` returns a `btn btn-sm btn-default` link with the escaped href, the icon, the escaped label and a `badge` holding the count, and `isValid()` is false without href. Verify it fails, then implement the class and verify it passes.
- [x] 3.2 Extend the scenario in `WorkspacesModuleTest` (red): the button bar built for a request to `workspaces_admin` in workspace 1 with `id=1` holds the conflicts button with count 1 linking to `workspaces_admin.conflicts` with `id=1`; no button in live, none on the route `workspaces_admin.conflicts`, none for another module, none in a workspace without conflicts. Verify it fails.
- [x] 3.3 Add a `ModifyButtonBarEvent` listener that reads the module and route from `$GLOBALS['TYPO3_REQUEST']`, returns without a request, counts with `ConflictingVersions::findFor()` and adds the badge button (left group); verify `WorkspacesModuleTest` passes.

## 4. Documentation and integration

- [x] 4.1 Update README "Resolving conflicts": the entry point is the "Conflicts" button in Web > Workspaces, listing the current workspace only; verify no mention of "Web > Workspace conflicts" remains (`grep -n "Workspace conflicts" README.md`).
- [x] 4.2 Run the unit and functional suites (`.Build/bin/phpunit -c Build/UnitTests.xml`, `.Build/bin/phpunit -c Build/FunctionalTests.xml`) and verify both are green and the functional count stays below 250.

## Workflow follow-up

- Commit the module removal as `[!!!][TASK]`.
- After merging, open the workspaces module in a workspace with a conflict in
  the DDEV backend and verify the badge shows, the view opens with the page
  tree and "Workspaces" selected, the resolve dialog opens from the list and
  the back button returns to the same page. DDEV serves the main checkout,
  not the worktree, so this check cannot run before the merge.
- Archive the change after review.
