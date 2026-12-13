# Workspaces Guard

Publishing a workspace version in TYPO3 copies the whole workspace row over
the live record. Every live change made after the version was created is
reverted silently, including fields the workspace never touched.

This extension keeps track of what each workspace version changed, detects
conflicts with live, keeps live changes of untouched fields when publishing,
and blocks publishing of versions that would overwrite live changes.

Requires TYPO3 13.4 with the system extension `workspaces`.

## Installation

```bash
composer require r3h6/workspaces-guard
vendor/bin/typo3 extension:setup
vendor/bin/typo3 workspacesguard:recompute
```

`extension:setup` adds the column `tx_workspacesguard_state` to every
workspace-aware table. The first `workspacesguard:recompute` run fills the
state of workspace versions that existed before the installation, while
their record history still exists (see below).

Then add a scheduler task "Execute console commands" with the command
`workspacesguard:recompute`. It catches live changes made without the
DataHandler (imports, Extbase, SQL). An hourly run is a reasonable start;
publishing always checks the current records anyway.

```text
vendor/bin/typo3 workspacesguard:recompute [--workspace=<id>]

Recomputed versions: 12
Conflicting versions: 2
Unverifiable versions: 1
```

## What is detected

For every workspace version of an existing live record the extension stores
the fields the workspace changed and the value each field had before the
first change in the workspace (its original value).

- A field is **in conflict** when the workspace changed it and live changed
  it to a different value since: the live value differs from both the
  original value and the workspace value. Both sides making the same change
  is no conflict.
- A relation field (inline, file references, MM such as categories) that the
  workspace did not change is in conflict when live changed it, because a
  live relation change cannot be carried into the version. Relations are
  compared by the records they point to, not by their number.
- A version is **unverifiable** when its changes cannot be determined: a
  version created before the installation whose history is gone and that
  differs from live, or whose relations differ from live.
- Live changes of fields the workspace did not change are no conflict.

The state is updated when a version is saved in its workspace, when the live
record is saved, when another workspace publishes the same record, and by the
recompute command. New records, delete placeholders and move pointers have no
state.

## Publishing

The guard runs on every publish through the DataHandler: the workspace
module, stage actions and the `workspace:autopublish` command. It checks each
version from the current records, not from the stored state, so live changes
made without the DataHandler right before publishing are caught too.

- **Kept from live:** every field the workspace did not change takes the
  current live value, so live edits survive the publish. Relation fields
  (inline, file references, MM) cannot be carried over; a live change to one
  of them is a conflict instead. Carrying the values over does not change the
  stage, so workspaces that publish only from the publish stage still work.
- **Blocked:** versions with a conflict and unverifiable versions are not
  published. Live record and version stay as they are. Records that
  ext:workspaces publishes together with a blocked record (an inline or file
  parent with its children) are blocked with it; unrelated records of the
  same publish are published.
- **Message:** each blocked record gets a DataHandler log entry (System >
  Log) naming the record, the workspace and the conflicting fields, or that
  the version is unverifiable, or which record blocked it. The publishing
  user also gets a notification. The workspace module ignores errors of its
  publish actions, so the notification appears with the next module the
  backend renders, for example after reloading the workspace module.

## Resolving conflicts

Conflicting and unverifiable versions are resolved in a dialog that shows,
per field, the original value, the current live value and the workspace
value. It opens from three places:

- **Web > Workspaces:** in every workspace, the docheader shows a
  "Conflicts" button with the count of blocked versions: highlighted as a
  warning when there are any, grey at 0. It opens a list of every blocked
  version in your current workspace, on pages you may see, with the
  conflicting fields, and a button back to the workspaces module; without
  blocked versions the list reports that none is blocked. In live there is
  no button.
- **Context menu** of a record: "Resolve workspace conflicts" appears when the
  record's version in your current workspace is blocked.
- **Record form:** a "Conflict with live: resolve" button next to each
  conflicting field opens the dialog for that field only.

For each field you choose:

- **Take live:** the version gets the current live value.
- **Keep workspace:** the version keeps its value. The field has no
  conflict until live changes it again.
- **Edit manually:** the version gets the value you enter.

Taking the live value or editing manually saves the version like a regular
edit: it is recorded in the history and the version moves back to the
editing stage, so it is reviewed again. Keeping the workspace value only
does not change the stage. Inline and file fields (for example images) only
offer "Keep workspace" and a link to edit the record, because their content
lives in child records that are resolved on their own.

For an unverifiable version the dialog lists every field that differs from
live; after deciding all of them the version is verifiable again.

Resolving needs the version's workspace as your current workspace and edit
access to the record. Otherwise the dialog is read-only and tells you why.

## Limitations

- Workspace changes made without the DataHandler leave no trace. Such a field
  counts as unchanged and takes the live value on publish.
- Versions created before the installation depend on their record history.
  The scheduler's garbage collection removes history after 30 days by
  default, so run the recompute command right after installing.
- Removing an inline child only with a delete command, without saving its
  parent, is not recorded as a change of the parent's relation field.
