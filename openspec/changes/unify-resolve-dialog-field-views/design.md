# Design

## Context

`Resolve.html` has three paths today: `MergeView` with the `Rendered`
section for rich text, `MergeView` alone for `input` and `text` fields, and a
value table for everything else. `RenderedMerge` builds the marked and
sanitized HTML for rich text only, and marks every change with a plain
`<mark>`. `merge-view.js` joins the chunk decisions into the manual value
and the rendered result.

Relation fields (inline, file, MM) are stored by `RecordValues` as lists of
live uids. Conflict detection flags an MM or inline field the workspace did
not touch when live changed it (conflict-detection spec, "Detect live
changes to relation fields the workspace did not change"). Its original is
not in `VersionState::$changed`, so `ConflictResolver` marks it
`originalKnown = false` and the dialog shows "unknown", although the
workspace value is the original. Non-MM list fields (`fe_group`, `group`
without MM, multiple select) are stored as their raw comma lists and do
record their original.

See proposal.md for the motivation and the spec delta for the behaviour.

## Goals / Non-Goals

**Goals:**
- One template section per field, driven by a field kind, instead of three
  paths.
- One marking scheme (workspace, live, both) for text, rich text and lists.
- Keep the domain responsible for merging and marking; the template and
  JavaScript only lay out and follow decisions.

**Non-Goals:**
- Changing conflict detection or the publish guard.
- A merge for inline and file fields: their content is resolved on the
  child records' own versions, as today.
- Preserving workspace order in list merges, or a merge of check bitmasks
  bit by bit.
- Labels of records the user may not read: titles are read like the record
  form does, and a uid without a readable record is shown as `[uid]`.

## Decisions

### Field kind decides the view
`ResolvableField` gets a `FieldKind` enum, set in `ConflictResolver` from the
record-type sub-schema it already resolves for rich text:

| Kind | TCA | Preview | Merge view |
|---|---|---|---|
| `RichText` | `text` with `enableRichtext` | sandboxed frames (as today) | source chunk grid |
| `MultiLineText` | `text` | escaped text, `pre-wrap` | source chunk grid |
| `SingleLineText` | `input` | inline merge (no switch) | — |
| `List` | `category`, `select` with `maxitems > 1` or a multiple render type, `group`; not when it holds one item (`maxitems` 1, `oneToOne`, `manyToOne`) | labels per item | uids + manual edit |
| `Child` | `inline`, `file` | titles of child records | — (keep workspace + edit link) |
| `Value` | everything else | label of the value | — (whole-value decision + manual) |

The `richText` flag is replaced by the kind. Text that is not valid UTF-8
keeps `merge = null` and is shown as raw values, as today.

Alternative: derive the kind in the controller. Rejected: the kind decides
whether a merge exists, which is domain logic.

### Lists reuse MergeResult with one chunk per item
A new `ListMerge` service merges two uid or value lists against an original
list and returns a `MergeResult` whose chunks are single items: an item kept
by both is `Unchanged`, an item added or removed by one side is `Workspace`
or `Live` (removed items have an empty text on that side), the same change
on both sides is `Same`. Without an original, each item in only one side is
a `Conflict` with the item on one side and an empty text on the other.
Order: live's items in live's order, then the items only the workspace
added, in workspace order.

`MergeResult` gets a separator (`''` for text, `','` for lists); its text
joins the non-empty chunk results with it. The browser joins the same way.
This keeps chunk decisions, "Use merge result" and the undecided check the
same for text and lists.

A list keeps "Edit manually" with the raw value list next to "Use merge
result", for an order or list the merge cannot produce. Both post a value,
so the merge result is posted as `decisions[f]=merge` with `merge[f]` and
the manual value as `decisions[f]=manual` with `manual[f]`;
`ResolveController` saves both as a manual resolution.

Alternative: a separate `ListMergeResult` and template path. Rejected: it
duplicates the decision handling the spec wants identical.

### Untouched relation fields get the workspace value as original
In `ConflictResolver::resolvableFields()`, a relation field that is not in
`changed` of a verifiable version has `originalKnown = true` and
`original = workspace value`. The merge then attributes all changes to live
and pre-fills the live list. Unverifiable versions keep an unknown original.

### One preview service builds every column
A new domain service `FieldPreview` (next to `RenderedMerge`) returns, per
field, the workspace, live and result columns as HTML fragments plus the
per-chunk fragments for the browser:

- Text kinds: each token escaped with `htmlspecialchars` (plain text) or
  kept (rich text, then sanitized as today), changed tokens wrapped in
  `<mark class="...">`.
- `List` and `Child`: each item replaced by its label and escaped. A side's
  column lists its own items with the ones it added marked, and the
  original items it removed struck through and marked, so a removal is
  visible too.
- `Value`: the label of the whole value, marked as a whole when the side
  changed it.

`RenderedMerge` is folded into `FieldPreview` (rich text is one case of it);
its tests move along.

Labels: lists of related records (MM, group, inline, file, live uids) use
`BackendUtility::getRecordTitle()` on the foreign table, read with
`BackendUtility::getRecord()`; plain values and non-MM select lists use
`BackendUtility::getProcessedValue()`, which resolves item labels like the
record form. `getProcessedValue()` is not used for MM fields because it
reads the relations by the record uid, not from the uid list the guard
compares.

### Two colours from mark classes
Marks carry `workspacesguard-ws`, `workspacesguard-live` or
`workspacesguard-both`. The workspace column only has `ws`/`both`, the live
column only `live`/`both`, the result column the class of each chunk's
kind. A decided conflict chunk gets the class of the chosen side (`both`
gives each part its side's class; an edited chunk is unmarked). Colours use
the TYPO3 state variables (`--typo3-state-info-bg` for the workspace,
`--typo3-state-success-bg` for live, `--typo3-state-notice-bg` for both),
so they follow the backend's dark mode. The sanitizer's `default` preset
keeps `class`, and the browser-side sanitizer in `merge-view.js` already
allows it.

### Result column follows the decision in the browser
Each field section carries the HTML of its workspace and live columns and,
for merges, the chunk fragments. `merge-view.js` fills the result column on
every change: "keep workspace" and "take live" copy that column's HTML,
"use merge result" or no decision show the merge result with placeholders,
"edit manually" shows the escaped manual value (rich text sanitized by
the browser-side sanitizer, frame or not), and a field without merge
and decision shows a "not decided" placeholder. Rich text keeps its frame
and the existing `srcdoc` update.

### Inline merge for single-line text
The three lines (workspace, result, live) are stacked rows, so each reads
as one sentence. Each conflict chunk shows in the result line as a numbered
placeholder; below the line one compact row per conflict chunk offers the
existing choices labelled with the chunk texts themselves
(`( ) pear  ( ) plum  ( ) both  ( ) edit`). The chunk inputs keep their
names, so saving does not change.

### One template section
`Resolve.html` loses the value table and the `Rendered` section in favour of
one `Field` section: header with label and switch (when the kind has one),
original line, the three preview columns, the merge view (source grid,
inline lines or list grid), then the existing `Decision` section. The
read-only dialog renders the same section without decision controls.

### Decisions made while implementing
- `FieldKind::List` covers `category`, `group` and `select` with
  `maxitems > 1` or the render types `selectMultipleSideBySide`,
  `selectCheckBox` and `selectTree`.
  A relation that holds one item (`maxitems` 1 or relationship
  `oneToOne`/`manyToOne`, such as `pages.shortcut`) is a `Value`: a set
  merge would turn a change on both sides into a two-item result.
- Labels: fields with `MM`, `inline`, `file` and `category` show the titles
  of the related records from the uid list (`getRecordTitle()`); all other
  fields use `getProcessedValue()`, per item for `List` fields.
- `Child` fields have no merge; `FieldPreview` runs `ListMerge` on them only
  to mark added and removed children in the workspace and live columns.
  Their result column says "not decided" until a decision.
- Conflict placeholders are numbered for every kind; the inline merge of
  single-line text repeats the number in front of each choice row.
- The original of rich text is shown as its text content
  (`strip_tags`), as the HTML source is hard to read.
- The sandboxed rich-text frames cannot read the backend's CSS variables,
  so `merge-preview.css` uses fixed light tints of the info, success and
  notice colours (the frame stays white in both themes, as before). In the
  dialog the marks mix the state colours with `color-mix()`, lighter in the
  light theme than in the dark one (`light-dark()`), as the full state
  colours hide the text.
- `dialog.field` and `dialog.decision` were only used by the value table and
  are removed; `dialog.mode.rendered` is renamed to `dialog.mode.preview`.
- The browser check ran on the worktree served with PHP's built-in server
  against the DDEV database, as the DDEV site serves the main checkout.

## Risks / Trade-offs

- [Many label lookups for long lists] → One `getRecord()` per uid is fine
  for the handful of categories a record has; no batching until it shows up.
- [List order differs from what the editor set in the workspace] → Spec
  states live order; the manual edit stays available for a custom order.
- [Marking HTML in plain text] → Plain text is escaped token by token before
  marking, so a `<` in a header can never become markup.
- [Folding `RenderedMerge` into `FieldPreview` touches tested code] → Move
  the existing unit tests unchanged first, then extend them.

## Open Questions

None; the contrast of the state colours was adjusted after a look in the
browser (see "Decisions made while implementing").
