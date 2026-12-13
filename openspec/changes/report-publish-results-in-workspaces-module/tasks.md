# Tasks

## 1. Keep guard entries out of the DataHandler error log

- [ ] 1.1 In `PublishGuardTest`, have the blocked publishes (conflict, unverifiable, SQL change, inline child) assert an empty `errorLog` instead of passing `expectErrors`, keeping the `USER_ERROR` sys_log assertions; verify the functional test fails
- [ ] 1.2 Write the notifier's log entries with `$dataHandler->BE_USER->writelog()` using the same type, action, record, pid and data; verify `PublishGuardTest` passes
- [ ] 1.3 Add a method to `PublishGuardTest` that creates more than `MassActionHandler::MAX_RECORDS_TO_PROCESS` versions in workspace 2, one of them in conflict within the first batch, and drives `MassActionHandler::publishWorkspace()` (init, then until `processed >= total`) as the module does; assert `error` is false on every call, all other versions are published and the conflicting one stays; verify it passes, and fails when 1.2 is reverted locally

## 2. Per-workspace option to publish over conflicts

- [ ] 2.1 Add `tx_workspacesguard_allow_conflicts` to `sys_workspace` via `Configuration/TCA/Overrides/sys_workspace.php` (check, default 0, after `publish_access`), `ext_tables.sql` and a new `Resources/Private/Language/locallang_db.xlf`; verify `typo3 extension:setup` adds the column and the field shows on the workspace record's publishing tab
- [ ] 2.2 Add a method to `PublishGuardTest` with workspace 1 set to allow conflicts: the conflicting version publishes its workspace value while an untouched live edit survives, an unverifiable version publishes all its values, a conflicting inline child publishes together with its parent, and each gets a `WARNING` sys_log entry naming the workspace and fields or `unverifiable`; assert a new workspace has the option off; verify the test fails
- [ ] 2.3 Introduce `PublishReport` and `OverriddenPublication` in `Classes/Domain/Model/`, have `PublishGuard::guard()` read the workspace option per version and return the report, narrow the `LogicException` in `keepLiveValues()` to unverifiable states, and update `PublishGuardHook` to unset only blocked publications; verify `PublishGuardTest` passes
- [ ] 2.4 Document the option in the README, including that untouched fields still keep live values and unverifiable versions publish as is; verify the text matches the spec scenarios

## 3. Collect publish outcomes in the session

- [ ] 3.1 In `PublishGuardTest`, replace the `NOTIFICATION_QUEUE` assertions with assertions on the backend user's session key `workspaces_guard.publishOutcomes`: one entry per blocked or overridden record with kind, record title, workspace title and field labels; assert the notification queue stays empty; verify the test fails
- [ ] 3.2 Replace `BlockedPublicationNotifier` with `PublishOutcomeNotifier`: write the log entries for both outcomes and append session entries (only when the user has a session, capped at the newest 100); drop the flash message; verify `PublishGuardTest` passes and the auto-publish case still logs without a session error

## 4. Summary route

- [ ] 4.1 Add a functional test for `PublishSummaryController`: after a publish with blocked and overridden records, the response is one summary with severity `error`, the record names per outcome, the workspace and the conflicts route URL; a second call returns `null`; only overridden records give severity `warning` without a URL; more than 10 records per outcome show "and N more"; verify the test fails
- [ ] 4.2 Add `PublishSummary` (domain model grouping the outcomes), `PublishSummaryController`, the AJAX route `workspacesguard_publish_summary` in `Configuration/Backend/AjaxRoutes.php` and the labels in `locallang.xlf`; verify the controller test passes

## 5. Show the summary in the workspaces module

- [ ] 5.1 In `WorkspacesModuleTest`, assert that rendering `workspaces_admin` in a workspace loads `@r3h6/workspaces-guard/publish-summary.js` and that live, the conflicts view and other modules do not; verify the test fails
- [ ] 5.2 Add the `LoadPublishSummary` listener on `ModifyButtonBarEvent`; verify `WorkspacesModuleTest` passes
- [ ] 5.3 Add `Resources/Public/JavaScript/publish-summary.js`, which wraps `sendRemoteRequest()` of `@typo3/workspaces/workspaces.js` when it exists, fetches the summary after a `getWorkspaceInfos` request and shows it with `@typo3/backend/notification.js` (an error stays open and has an action to open the conflicts view); verify in the browser with the playwright-cli skill: row publish, selection publish, publish whole workspace and the stage publish of a conflicting record each show one summary, and a clean publish shows none
- [ ] 5.4 Describe the summary in the README "Resolving conflicts" section; verify it matches the spec scenarios

## 6. Integration

- [ ] 6.1 Run the full unit and functional suites, check the functional test count stays below 250, and run `openspec validate report-publish-results-in-workspaces-module --strict`; verify all pass
- [ ] 6.2 Publish a conflicting record from the workspace preview, then open the workspaces module in the browser; verify the summary names it once and does not come back after a reload of the grid
