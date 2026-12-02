# Proposal

## Why

The resolve dialog shows the original, live and workspace value of a field
as plain text side by side in a table. For long text, and especially for
rich text that is stored as one long line of HTML, editors cannot see what
changed, and "edit manually" only offers a small textarea with the workspace
value, so merging both changes means copying text by hand.

## What Changes

- Text fields (TCA `input` and `text`, rich text included) get a three-column
  merge view in the resolve dialog: workspace on the left, the result in the
  middle, live on the right. Changes are highlighted against the original
  value.
- The dialog merges the workspace and live changes of a text field
  automatically where they do not overlap and pre-fills the result with
  them. Overlapping changes are shown as conflict chunks.
- The user decides each conflict chunk: take workspace, take live, take
  both, or edit the chunk. The field can be resolved once every conflict
  chunk is decided. "Keep workspace" and "take live" for the whole field
  remain available.
- The merged result is saved as a manual value, so saving, history, stage
  reset and permission checks stay as they are.
- For unverifiable versions there is no original value: the merge view
  compares workspace and live, every difference is a conflict chunk and
  nothing is merged automatically.
- The dialog opens in a full-size modal.
- Other field types (select, check, number, date) keep the current choices;
  inline and file fields are unchanged.

Out of scope: merging automatically outside the dialog (conflict detection
and publishing are unchanged), rich text editing inside the merge view, and
merging relation fields.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `conflict-resolution`: the dialog shows text fields as a merge view
  instead of plain values side by side, pre-fills non-overlapping changes
  and lets the user resolve conflicts chunk by chunk.

## Impact

- Domain: a new text merge service (tokenizer, diff and three-way merge) in
  `Classes/Domain/`, covered by unit tests. No new Composer dependency.
- `ResolvableField` / `ResolveController` provide merge chunks for text
  fields; `Resources/Private/Templates/Resolve.html` renders the merge view.
- New JavaScript module that builds the result from the chunk decisions and
  submits it as the manual value; `resolve-dialog.js` opens the modal in
  full size.
- New labels in `locallang.xlf`.
- No change to the database, TCA, `ConflictResolver::resolve()` or the
  posted form fields (`decisions[...]`, `manual[...]`).
