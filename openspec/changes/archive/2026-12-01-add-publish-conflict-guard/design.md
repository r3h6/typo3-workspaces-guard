# Design

## Context

See proposal.md for the motivation and specs/ for the required behavior.

Relevant core behavior (TYPO3 v13.4, unchanged in v14.3):

- `versionizeRecord()` creates a version as a full copy of the live row.
- Every DataHandler update writes `sys_history` with `oldRecord`/`newRecord`
  of the changed fields. In a workspace the update targets the version uid,
  so the version's history rows have `recuid = <version uid>` and
  `workspace = <id>`.
- `DataHandlerHook::version_swap()` (ext:workspaces) loads the whole version
  row, drops the fields equal to live (`compareFieldArrayWithCurrentAndUnset()`)
  and writes the rest over live with a raw UPDATE. It keeps unique fields,
  uuid fields, sorting (except moves), the creation date and the translation
  parent from live.
- `processCmdmap_preProcess` cannot veto a command. `processCmdmap_beforeStart`
  can rewrite `$dataHandler->cmdmap`, and ext:workspaces uses it to expand
  publish commands with dependent records (`CommandMap`, `@internal`).
- A DataHandler update in a workspace resets `t3ver_stage` to 0 (editing).
- The scheduler's garbage collection removes `sys_history` rows after 30
  days by default.

## Goals / Non-Goals

**Goals:**

- Run on TYPO3 v13.4; keep the domain logic free of v13-specific backend
  APIs so v14 support only adds adapters.
- Make conflict detection a pure function of three inputs (version row, live
  row, stored state), so it can be unit tested without a database.

**Non-Goals:**

- Merging inside a field (text diff, FlexForm sheets).
- Conflicts of new records, delete placeholders and move pointers.
- Changes to ext:workspaces' own module UI in v13.

## Decisions

### D1: The version's own history, not a base snapshot

The changed fields and their original values come from the version's
`sys_history` rows. The original value of a field is `oldRecord[field]` of the
earliest history row that touches it, because until then the version still
held the value copied from live.

Alternatives considered:

- *Snapshot of the live row at version creation*: a second source of truth
  that has to catch every creation path (datamap, delete placeholder, move,
  inline children, localization) and does not exist for versions created
  before installation.
- *Live history since version creation*: misses live writes outside
  DataHandler (Extbase, imports, SQL) and needs the version's creation time.
  Not needed, because conflicts are checked against the current live row.

### D2: State in a JSON column on the version row

A nullable JSON column `tx_workspacesguard_state` is added to every table with
`ctrl.versioningWS` through an `AlterTableDefinitionStatementsEvent` listener.
It is not added to TCA, so FormEngine and DataHandler ignore it.

```json
{
  "changed":   { "header": { "original": "Intro" } },
  "conflicts": ["header"],
  "unverifiable": false,
  "checked":   1764500000
}
```

- `changed`: facts copied from history, written once per field. Kept so the
  data survives history garbage collection. `null` means unknown.
- `conflicts`, `unverifiable`: derived cache for cheap display (field wizard,
  context menu, overview). Never used for enforcement.
- Live rows always have `NULL`. Live rows are never written, and the value is
  cleared after publishing because the version row becomes the live row.

Alternatives considered:

- *A `t3ver_conflicts` column*: `t3ver_` is core's namespace.
- *Own table keyed by table and version uid*: needs garbage collection for
  discarded versions and a join per table. The column disappears together
  with the version.

### D3: Domain model

`Classes/Domain/` holds the rules, the TYPO3 edges stay thin:

- `VersionState` (value object): changed fields with originals, conflicts,
  unverifiable flag; serializes to and from the JSON column.
- `ConflictDetector` (service): computes a `VersionState` from the version
  row, the live row, the existing state and the comparable fields of the
  table. Implements the rules of the conflict-detection spec, including
  "unchanged relation field differs from live" and "no history and no
  difference means no changes".
- `ComparableFields`: from TCA, the fields to compare. Excludes uid, pid,
  `t3ver_*`, the creation, update and sorting fields, the translation
  bookkeeping fields (`l10n_parent`, `l10n_source`, `l10n_diffsource`,
  `l10n_state`), the edit lock, and the fields core keeps from live on publish
  (unique, uuid). Marks relation fields (inline, file, MM, group/select with
  MM).
- `VersionHistory` (repository): earliest original value per field from
  `sys_history` for one version.
- `VersionStateRepository`: reads and writes the column with raw queries.
- `RecordValues` (repository): reads the comparable values of a live record or
  a version. Relation fields are resolved to the list of related live
  uids (RelationHandler in the record's workspace with live reference ids),
  so `ConflictDetector` compares relations by content, not by count.

Values are compared as their database string representation, with `NULL`
distinct from the empty string.

Spike outcome (2.1, v13.4): a fresh version has the same values as live in
inline, file and MM fields. Versioning copies the inline children as child
versions (`t3ver_oid` = live child) and the MM rows to the version uid, and
the row values of these fields are relation counts. The rows hold relation
counts, so a live change that keeps the count (a category replaced by another)
is invisible in the row. Decision: relation fields are compared as resolved
lists of related live uids (`RecordValues`). Further findings:

- Translation bookkeeping fields are named per table (`l18n_parent` and
  `l18n_diffsource` in tt_content), so `ComparableFields` reads them from
  `ctrl` (`transOrigPointerField`, `transOrigDiffSourceField`,
  `translationSource`) instead of using fixed names.
- Creating a version writes an insert history row (`actiontype` 1) with the
  whole row for the version uid. `VersionHistory` only reads update rows
  (`actiontype` 2).
- Editing an inline child in a workspace versions the child only; the parent
  row does not change. A child's field conflicts are detected on the child's
  own version.

### D4: Refresh triggers

- DataHandler `processDatamap_afterDatabaseOperations`:
  - in a workspace, for an updated version: snapshot the comparable values
    of the version (or of the live record, if the write creates the version)
    in `processDatamap_preProcessFieldArray`, compare them with the version
    after all operations (`processDatamap_afterAllOperations`), add every
    written field whose value changed and that is not in `changed` yet with
    its snapshot value as original, then recompute. A snapshot instead of the
    latest history row, because history holds only counts for relation
    fields (and nothing when the count stays), and because an original
    rebased by "keep workspace" must not be replaced by an older history
    value. Only fields in the incoming data count, since DataHandler
    normalizes other fields (NULL to '') while creating the version;
  - in live, for an updated record: recompute all its versions.
- `AfterRecordPublishedEvent`: recompute the remaining versions of the
  published live record in other workspaces, and set the column of the live
  row to `NULL`.
- CLI command `workspace:guard:recompute [--workspace=<id>]`: rebuilds
  `changed` from history for versions with a `NULL` state (a relation field
  whose list differs from live cannot be attributed from history, so such a
  version is unverifiable), recomputes all
  versions, and prints the counts. Runs once after installation and
  periodically as a scheduler task, which catches live writes outside
  DataHandler.

### D5: Publish guard in `processCmdmap_beforeStart`

The guard's hook is registered after ext:workspaces' hook. The package depends
on `typo3/cms-workspaces`, so its `ext_localconf.php` loads later and its
entry follows in the hook array. That way it sees the cmdmap already expanded
with dependent records.

For every `version` command with action `publish`/`swap`:

1. Recompute the state from the current rows (not from the cache).
2. If not blocked: copy the live value into the version for every
   non-relation comparable field that the workspace did not change, using a
   raw UPDATE. Not using DataHandler avoids the stage reset (spec: keeping
   live values does not change the stage).
3. If blocked (conflict or unverifiable): remove the command and all commands
   of the same dependency group from the cmdmap, write a DataHandler log
   entry (`USER_ERROR`) and enqueue a flash message.

Dependency groups: ext:workspaces' `DependencyResolver`/`CommandMap` are
`@internal`. The guard derives groups itself from inline/file parent-child
relations of the records in the cmdmap. A blocked child blocks its parent and
siblings, and a blocked parent blocks its children. Relying on the internal
classes stays the fallback if this proves incomplete.

Spike outcome (2.3, v13.4): the hook array lists `workspaces`,
`workspacesInternalTables` and then the guard, and a hook registered after
them receives the expanded cmdmap (publishing tt_content 10 also contains the
publish command of its file reference). The workspace module does not show
DataHandler errors after an AJAX publish: `publishSingleRecord()` and the
stage actions drop `errorLog`, and the module JS never reads `result.error`.
The guard therefore enqueues its message as a session flash message in the
notification queue (`FlashMessageQueue::NOTIFICATION_QUEUE`), which the
backend shows as a notification on the next rendered module. Callers that
print the DataHandler log (record edit, `tce_db`) also show the log entry.

### D6: Resolve dialog

- A backend route renders the dialog. Openers show it with
  `Modal.advanced({ type: Modal.types.iframe })` and reload their view when it
  closes. Parameters: table, version uid, optional field.
- Writes:
  - "take live" and "edit manually": DataHandler datamap in the version's
    workspace (history, permissions, stage reset as required).
  - Afterwards, for every resolved field including "keep workspace", the
    field's `original` is set to the current live value, so the field is
    rebased. For "keep workspace" only the column is written, so the stage
    stays.
  - Unverifiable versions: every field that differs from live is listed.
    Resolving builds `changed` from the decisions, which makes the version
    verifiable.
- The dialog is read-only unless the user's current workspace is the
  version's workspace and the user may edit the record.
- Inline and file fields offer only "keep workspace" and a link to the
  record form: their value is a set of child records with own versions, so
  there is no single live value to write. MM fields take the live uid list
  through DataHandler.

### D7: Entry points

- Overview module (`web` main module, plain backend controller): queries the
  column across all workspace-aware tables (`IS NOT NULL` and has conflicts
  or is unverifiable), filtered by the user's workspace access.
- Context menu: an `ItemProvider` for records, shown when the version in the
  current workspace has conflicts or is unverifiable.
- Field wizard: added to every column of workspace-aware tables in an
  `AfterTcaCompilationEvent` listener, so tables from extensions loaded later
  are covered. It renders only when the edited row's state lists the field as
  conflicting.

Spike outcome (2.2, v13.4): `EditDocumentController` maps the live uid to the
version uid of the current workspace before FormEngine runs, and FormEngine
loads that row with `SELECT *` without overlay. `databaseRow['uid']` is the
version uid, there is no `_ORIG_uid`, and columns outside TCA (such as
`t3ver_oid`, and therefore the state column) are present. The field wizard
reads the state from `databaseRow` directly.

## Risks / Trade-offs

- [Workspace edits outside DataHandler leave no history, so the field counts
  as untouched and is overwritten with live on publish] → Accepted. Workspace
  editing goes through DataHandler in practice; documented as a limitation.
- [History of an old version is already garbage collected] → The version is
  unverifiable and blocked until a user resolves it. Running the recompute
  command right after installation saves what history still exists.
- [Hook order relative to ext:workspaces differs from the assumption] →
  Functional test that publishes an inline parent with a conflicting child.
- [Own dependency grouping misses relations that ext:workspaces groups] →
  Fall back to the `@internal` CommandMap/DependencyResolver; covered by the
  same functional test.
- [Relation fields differ between version and live without a live change,
  causing false conflicts] → Ruled out by the spike (D3).
- [Relation field values are counts, so a live change that keeps the count
  (a category replaced by another) is not detected] → Relation fields are
  compared as resolved lists of live uids (D3, D4).
- [The workspace module does not show DataHandler errors after an AJAX
  publish] → Confirmed by the spike; the guard enqueues a session
  notification that appears on the next rendered module (D5).
- [Large original values (bodytext) inflate the JSON column] → Accepted;
  only fields the workspace changed are stored.

## Migration Plan

Install the extension, run the database schema update (adds the column),
run `workspace:guard:recompute` once, and register it as a scheduler task.
Uninstalling leaves an unused column behind.

## Open Questions

- Placement and name of the overview module in the module menu.
- Interval recommended for the scheduler task.
