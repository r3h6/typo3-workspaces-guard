# Design

## Context

"Use merge result" already reaches the domain as `Resolution::Manual`: the
controller maps the posted choice `merge` to `Manual` and passes
`merge[<field>]` (the merged text with the chunk decisions applied by
`merge-view.js`) as the value. The "Edit manually" choice uses the same
case with `manual[<field>]`. The record form link (`editUrl`) is built for
every dialog but rendered only for inline and file fields.

```mermaid
flowchart LR
    ws[decisions = workspace] --> KW[Resolution::KeepWorkspace]
    live[decisions = live] --> TL[Resolution::TakeLive]
    merge["decisions = merge + merge[field]"] --> M[Resolution::Manual + value]
    manual["decisions = manual + manual[field]"] -.removed.-> M
```

## Goals / Non-Goals

**Goals:**
- One editing surface per field in the dialog: the chunk "Edit" of a
  conflict chunk.
- Domain names that say what is left: saving a merge result.

**Non-Goals:**
- Server-side validation of the posted merge result against the chunks.
  A user with edit access may post any value, as before; the record form
  allows the same.
- Changes to the chunk "Edit" textarea itself (see the TODO.md line-feed
  entry).

## Decisions

### Rename `Resolution::Manual` to `Resolution::Merge`
The case stays, because the merge result needs a value; it is renamed to
`Merge` backed by `merge`, and `FieldDecision::$manualValue` to
`$mergedValue`. With the backing value equal to the posted choice, the
controller drops its `MERGE_RESULT` special case and maps every choice
with `Resolution::tryFrom()`; a posted `manual` becomes an unknown choice
and is ignored like any other.

Alternative: keep the name `Manual`. Rejected: nothing manual is left, and
the breaking rename costs nothing under the no-backwards-compatibility rule.

### One record form link per dialog
The link is rendered once, next to the submit button, whenever the user may
resolve. Inline and file fields lose their own link and keep only "keep
workspace" with a hint that points at it.

Alternative: one link per field. Rejected: `editUrl` opens the whole record,
so per-field links repeat the same target in every frame.

### Leaving the dialog for the form
The link opens the form in place of the dialog (`target="_top"`, as today);
decisions not yet saved are lost. Users decide first and edit after saving,
which the stage hint says.

## Risks / Trade-offs

- [A clean but wrong merge can no longer be corrected in the dialog] → save
  the merge result (or keep workspace) and fix the value in the form.
- [Custom list order is no longer set in the dialog] → same, in the form.
- [Following the link drops undecided choices] → the stage hint tells to
  save first; no confirmation dialog is added.
