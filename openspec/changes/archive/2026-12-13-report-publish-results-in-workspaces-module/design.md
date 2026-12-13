# Design

## Context

`PublishGuardHook::processCmdmap_beforeStart()` asks `PublishGuard::guard()`
for blocked publications, removes them from the command map and calls
`BlockedPublicationNotifier`. The notifier writes a log entry through
`$dataHandler->log(..., USER_ERROR, ...)`. That call also appends to
`$dataHandler->errorLog`, because DataHandler adds every entry with
`error > 0` there. It also enqueues one session-stored `FlashMessage` per
record into `FlashMessageQueue::NOTIFICATION_QUEUE`, which only
`ModuleTemplate` renders, on the next full module render.

The core workspaces module (TYPO3 13.4) publishes through the AJAX route
`workspace_dispatch`:

| Action | Handler | Result |
|---|---|---|
| Row publish | `ActionHandler::publishSingleRecord()` | nothing |
| Selection publish | `ActionHandler::executeSelectionAction()` | `error` from `errorLog` |
| Publish whole workspace | `MassActionHandler::publishWorkspace()`, batches of 30 | throws on `errorLog` before it stores progress, returns `total: 0` |
| Send to the publish-execute stage | `ActionHandler::sendToSpecificStageExecute()` | nothing about the publish |

`backend.js` ignores all of these results and then reloads the grid with a
`getWorkspaceInfos` request. `backend.js` and `preview.js` both extend the
class exported by `@typo3/workspaces/workspaces.js`, and every request goes
through its `sendRemoteRequest()`. There is no event or hook on the client
side.

## Goals / Non-Goals

**Goals:**
- One summary per publish action, shown when the grid reloads.
- No guard entry in `DataHandler::errorLog`.
- A per-workspace switch that turns the guard from blocking into reporting.

**Non-Goals:**
- A notification inside the workspace preview itself. Its publishes are
  reported the next time the workspaces module grid loads.
- Changing the pre-publish modals of core (no extension point).
- Refreshing the conflicts badge in the docheader after an AJAX publish.

## Decisions

### The guard returns a report with three outcomes

`PublishGuard::guard()` returns a `PublishReport` holding:
- `blocked`: `BlockedPublication`, as today
- `overridden`: new `OverriddenPublication`, which holds the publication
  and its `VersionState`

For each publication, the guard reads the workspace from the version's
`t3ver_wsid` and asks `sys_workspace.tx_workspacesguard_allow_conflicts`.
The lookup is cached per workspace uid for one `guard()` call.

```mermaid
flowchart TD
    P[publication] --> S{state blocked?}
    S -- no --> K[keep live values of untouched fields] --> OK[published]
    S -- yes --> W{workspace allows conflicts?}
    W -- no --> B[blocked, with its group]
    W -- yes --> U{unverifiable?}
    U -- no --> K2[keep live values of untouched fields] --> O1[overridden: conflicts]
    U -- yes --> O2[overridden: unknown changes, published as is]
```

A version that is overridden but in conflict still goes through
`keepLiveValues()`. Its conflicting fields are in `VersionState::changed`,
so only the untouched fields take live values. The `LogicException` in
`keepLiveValues()` narrows to unverifiable states, the only ones without
`changed`. Overridden versions never enter `PublishDependencies`, so their
groups publish together.

Alternatives considered:
- Let the hook skip the guard for such workspaces: untouched fields would
  lose their live values, and nothing would be logged.
- A global extension setting: all or nothing, and it would not follow the
  workspace into auto-publish the way the user expects.

### Log through the backend user, not `DataHandler::log()`

`PublishOutcomeNotifier`, which replaces `BlockedPublicationNotifier`,
writes its entries with `$dataHandler->BE_USER->writelog()`. It uses the
same type, action, table, record, pid and data that `DataHandler::log()`
would use, and adds nothing to `errorLog`. Blocked records stay
`USER_ERROR`. Overridden records are logged as `WARNING` with the
overwritten fields, or `unverifiable: true`.

This alone fixes the mass publish: `MassActionHandler::processData()` no
longer throws, stores its progress and continues with the next batch.

Alternatives considered:
- Log at `MESSAGE` level through `DataHandler::log()`: hides a block
  among regular entries in the log module.
- Remove the guard's entries from `errorLog` after the run: other code
  that reads `errorLog` in between would still see them.

### Outcomes are kept in the backend user session

The notifier appends one entry per outcome to the session key
`workspaces_guard.publishOutcomes`. Each entry is resolved when it is
written: kind, record title and key, workspace title, field labels and
blocking record. That way, assembling the summary later needs no record
lookups, and published records still have their names. The notifier only
writes entries when the backend user has a session. The CLI user of
auto-publish has none and gets the log entries only.

The per-record `FlashMessage` goes away, so no late toast competes with
the summary.

Alternatives considered:
- Keep `NOTIFICATION_QUEUE` and drain it over AJAX: one message per record
  can't be merged into one summary, and the queue also holds messages
  from core.
- Return the outcome in the AJAX response: core's handlers build their
  responses themselves and drop anything we would add.

### Summary route, built from the drained outcomes

A new AJAX route `workspacesguard_publish_summary` with
`PublishSummaryController` reads and clears the session key. It returns
the JSON `null` when there are no outcomes, otherwise
`{severity, title, message, conflictsUrl, conflictsLabel}`:
- `severity` is `error` if any record was blocked, else `warning`.
- `message` lists the records per outcome: not published, published over
  conflicts (with fields), published with unknown changes. It shows at most
  10 per outcome and then "and N more".
- `conflictsUrl` is the conflicts route of the module for the page `id`
  the module passes, only when a record was blocked; otherwise `null`.
- `conflictsLabel` is the label of the notification action, because the
  module's `TYPO3.lang` does not hold the extension's labels.

The message is one paragraph of sentences, one per outcome, because the
notification renders its message as plain text.

Each session entry is a `PublishOutcome` (domain model) with kind
(`blocked` or `overridden`), record key and title, workspace title, field
labels, `unverifiable` and the title of the blocking record. Whether the
user has a session is checked by calling `getSession()`, which fails on a
user without one; core offers no other check.

The texts come from `locallang.xlf`. `PublishSummary` (domain model) groups
and counts, and the controller renders it.

### A JS module patches `sendRemoteRequest()` and shows the summary when the grid reloads

`Resources/Public/JavaScript/publish-summary.js` imports the class from
`@typo3/workspaces/workspaces.js` and wraps
`Workspaces.prototype.sendRemoteRequest`. After a request whose payload
(an object or an array of them) contains the method `getWorkspaceInfos`
resolves, it fetches the summary route and shows the result with
`@typo3/backend/notification.js`. Error summaries stay until the user
closes them (duration 0), and offer an action that opens `conflictsUrl`.

```mermaid
sequenceDiagram
    participant UI as backend.js
    participant Patch as publish-summary.js
    participant Srv as workspace_dispatch
    participant Sum as publish summary route
    UI->>Srv: publishSingleRecord / executeSelectionAction / publishWorkspace...
    Srv-->>UI: result (ignored)
    UI->>Patch: sendRemoteRequest(getWorkspaceInfos)
    Patch->>Srv: original request
    Srv-->>Patch: grid data
    Patch->>Sum: GET
    Sum-->>Patch: summary or null
    Patch-->>UI: Notification.error/warning
```

The module also fetches the summary once when it loads: core's first
`getWorkspaceInfos` may run before the module has patched the method, and
outcomes from the workspace preview must still show when the module opens.
All fetches run one after another, so the session is read again only after
the previous fetch cleared it and nothing is shown twice.

Every publish flow ends with exactly one `getWorkspaceInfos`, also the mass
publish after all its batches. So one summary covers the whole action,
and opening the module picks up outcomes from the preview. Filtering the
grid also triggers a fetch, which is empty and cheap.

Alternatives considered:
- Fetch after every publish method: needs the list of method names, and
  shows one summary per mass-publish batch.
- Wrap `window.fetch`: just as internal, and harder to read.

A new `ModifyButtonBarEvent` listener, `LoadPublishSummary`, loads the
module on the main route of `workspaces_admin` in a workspace. It uses the
same module check as `AddConflictsButton`. That is the second occurrence,
so the check stays duplicated for now.

### Workspace option

`Configuration/TCA/Overrides/sys_workspace.php` adds the check field
`tx_workspacesguard_allow_conflicts` (default 0) after `publish_access` on
the publishing tab. `ext_tables.sql` adds the column. The label and
description go into a new `locallang_db.xlf`.

The worktree used for implementation has no TYPO3 installation of its own.
The column and the publishing tab were checked with a throwaway SQLite
installation (`typo3 setup`, `extension:setup`) under the ignored
`config/` and `var/` directories, served with `php -S`, which also served
the browser checks of the summary.

## Risks / Trade-offs

- [`sendRemoteRequest()` and the `getWorkspaceInfos` method name are
  internal to core and may change in a TYPO3 update] → The patch checks
  that the prototype method exists and does nothing otherwise. Outcomes
  then wait in the session until the patch works again. A manual check
  with the browser is part of the tasks, because the project has no JS test
  setup.
- [Publishing over conflicts loses live edits] → Off by default, and
  every such publish leaves a warning log entry and appears in the summary.
- [Session entries pile up when the workspaces module is never opened] →
  Capped at the newest 100 entries, and they end with the session.
- [`PublishGuard::guard()` changes its return type, and
  `BlockedPublicationNotifier` is replaced] → Breaking for PHP callers,
  marked `[!!!]`.
