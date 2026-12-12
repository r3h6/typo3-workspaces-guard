# Proposal

## Why

The resolve dialog shows every kind of field differently: rich text as a
rendered preview, single-line text as a source grid that splits one
sentence into several rows, and all other fields as raw database values
(category uids, "Original: unknown"). Editors are not used to reading
diffs, so they need one readable view for every field that shows who
changed what and what the outcome of their decision is.

## What Changes

- Every conflicting field is shown in the same frame: workspace, result
  and live side by side, then the decision. The result column always shows
  the outcome of the current decision (keep workspace, take live, merge
  result or manual value).
- Every field gets a readable preview by default, with a switch to its
  merge (detail) view where it has one:
  - rich text: rendered as today; merge view is the source chunk grid
  - multi-line text: escaped text with line breaks; merge view is the
    source chunk grid
  - single-line input: an inline merge view, one line per side, where
    conflict chunks are decided in place; it needs no switch
  - multi-value list fields (category, MM relations, multiple select,
    group): the labels of the related records or items
  - single values (single select, check, date, number, ...): the label
    as shown in the record form
  - inline and file fields: the titles of the child records
- Changes are marked in two colours: one for what the workspace changed,
  one for what live changed, in every column, including the result. Only
  the changed parts are coloured.
- Multi-value list fields get a three-way set merge: an item added or
  removed by one side is taken over, so with a known original there is no
  conflict; without one, each item in only one side is a conflict. The result is pre-filled and can be
  saved with "Use merge result", like text fields. Manual editing keeps the
  raw value list.
- An untouched relation field that conflicts because live changed it
  shows the workspace value as original instead of "unknown": the
  workspace did not change it, so its value is the original.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `conflict-resolution`: one field frame with a result column that follows
  the decision for all fields, a readable preview for every field, marks
  per side in two colours, the inline merge view for single-line input,
  the set merge for multi-value list fields, and the known original of
  untouched relation fields. Replaces the side-by-side value table and
  extends the rendered mode beyond rich-text fields.

## Impact

- `Classes/Domain/`: a service that builds the readable preview of any
  `ResolvableField`, a list merge next to `TextMerge`, and the original of
  untouched relation fields in `ConflictResolver`.
- `ResolvableField` / `MergeResult`: carry list merges and the field kind
  the dialog renders.
- `Resources/Private/Templates/Resolve.html`: one field section instead of
  the merge view and the value table; `merge-view.js` and the dialog CSS
  for the result column, the inline merge and the side colours.
- Conflict detection and the publish guard do not change.
- Labels come from TYPO3 core (`BackendUtility`); no new dependency.
