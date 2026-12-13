# Proposal

## Why

When a workspace is published from the workspaces module, the guard skips
conflicting records, but the user is not told at the time. The module
publishes over AJAX and ignores the response. The guard's "Not published"
notification waits in the session until some later full module render,
where it shows up out of context. On top of that, the guard's error log entry fills
`DataHandler::errorLog`, which makes core's "publish whole workspace" throw
and likely stop after the first batch of 30 records without saying so.
Some workspaces also need to publish despite conflicts, which the guard
does not allow today.

## What Changes

- After any publish action in the workspaces module (row publish, selection
  publish, publish whole workspace, send to the publish-execute stage) the
  user sees one summary notification. It lists the records that were not
  published and the records that were published over conflicts or with
  unknown changes, and links to the conflicts view when records were
  blocked.
- The guard collects publish outcomes per backend user session, and the
  module fetches and clears them once the grid reloads. Publishes from other
  backend views (for example the workspace preview) are reported on the next
  load of the workspaces module grid. The per-record notification on the
  next module render goes away.
- The guard's log entries no longer go into `DataHandler::errorLog`, so
  publishing the whole workspace processes all batches.
- New per-workspace option "Allow publishing over conflicts" (off by
  default). When it is on, nothing is blocked: in conflicting fields the
  workspace value wins, untouched fields still keep their live value, and
  unverifiable versions are published as core publishes them. Each such
  publish is logged as a warning and reported in the summary.
- **BREAKING**: new field `tx_workspacesguard_allow_conflicts` on
  `sys_workspace` (TCA and database schema).
- **BREAKING**: `PublishGuard::guard()` returns a publish report with
  blocked and overridden publications instead of a list of blocked
  publications; `BlockedPublicationNotifier` is replaced.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `publish-guard`: blocking conflicting and unverifiable versions depends
  on the new workspace option. Reporting changes to one summary shown
  right after the publish action in the workspaces module, and block
  entries no longer count as DataHandler errors. New requirements cover the
  per-workspace option and the whole-workspace publish completing every
  batch.

## Impact

- `Classes/Domain/Service/PublishGuard.php`, `Classes/Hook/PublishGuardHook.php`,
  `Classes/Messaging/BlockedPublicationNotifier.php`, domain models for
  publish outcomes.
- New AJAX route and controller returning the pending publish summary; new
  JS module loaded in the workspaces module that patches core's
  `@typo3/workspaces/workspaces.js` `sendRemoteRequest()`. This is internal
  core JS with no supported hook.
- `Configuration/TCA/Overrides/sys_workspace.php`, `ext_tables.sql`,
  `locallang.xlf`, `locallang_db.xlf`, README.
- Tests: `PublishGuardTest`, `WorkspacesModuleTest` and a test for the new
  controller.
