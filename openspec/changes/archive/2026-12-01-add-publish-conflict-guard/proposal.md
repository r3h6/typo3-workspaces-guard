# Proposal

## Why

Publishing a workspace version in TYPO3 copies the whole workspace row over
the live record. Every live change made after the version was created is
silently reverted, including fields the workspace never touched, and the
workspace module's two-way diff presents these reverts as workspace changes.
Editors lose work without any notice, and nobody can see or resolve the
collision before it happens.

## What Changes

- New TYPO3 extension `r3h6/workspaces-guard`, targeting TYPO3 v13 first
  (v14 support follows in a later change).
- Track, per workspace version, which fields the workspace changed and the
  value each field had before the workspace changed it. The data is taken
  from the version's own `sys_history` and kept in a JSON column on the
  version row, so it survives history garbage collection. The extension also
  works when installed into an existing project with open workspace versions.
- Detect conflicts by comparing these original values with the current live
  record: a field is in conflict when both the workspace and live changed it
  to different values.
- Guard publishing: fields the workspace did not change take the live value,
  so live edits survive. Records with a real conflict, and versions whose
  changes cannot be determined, are not published together with their
  dependent records, and the user is told why.
- Let backend users resolve conflicts field by field in a modal (take live,
  keep workspace, edit manually). The modal is opened from an overview
  module, a record context menu and a field wizard next to the conflicting
  field.
- Provide a CLI command that recomputes the conflict state of all versions,
  for use as a scheduler task and to fill the state for versions that
  existed before installation.

Out of scope: auto-merging relation fields (inline, file, MM), notifications,
integration into the v14 workspace module, and a warning before deleting a
live record that has workspace versions.

## Capabilities

### New Capabilities

- `conflict-detection`: tracks which fields a workspace version changed and
  their original values, determines conflicts against the live record and
  keeps this state current.
- `publish-guard`: carries live changes of untouched fields into a version
  on publish and blocks publishing of conflicting or unverifiable versions.
- `conflict-resolution`: lets backend users find conflicting versions and
  resolve conflicts field by field.

### Modified Capabilities

None.

## Impact

- New extension package (composer.json, Services.yaml, ext_localconf.php),
  depending on `typo3/cms-workspaces`.
- Database: one nullable JSON column added to every workspace-aware table.
- Hooks into the DataHandler command and data map processing; every publish
  path that uses DataHandler (workspace module, stage actions, auto-publish
  CLI) is affected.
- Backend: new module, modal route, context menu item and FormEngine field
  wizard added to all columns of workspace-aware tables.
