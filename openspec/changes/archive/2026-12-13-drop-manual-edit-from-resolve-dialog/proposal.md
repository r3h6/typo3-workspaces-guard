# Proposal

## Why

The resolve dialog offers two ways to edit a text field: the "Edit" choice
of each conflict chunk in the merge view and an "Edit manually" textarea for
the whole field. The textarea starts from the workspace value and silently
discards every chunk decision, shows rich text as raw HTML and takes any
string for select and relation fields. The record form already edits these
fields properly. The dialog should decide between the sides and leave
editing to the form.

## What Changes

- Drop the "Edit manually" choice and its `manual[<field>]` textarea from
  every field of the resolve dialog. The only editing left in the dialog is
  the "Edit" choice of a conflict chunk in the merge view.
- Offer a link to the record form for every dialog, not only for inline and
  file fields, so a value the merge does not produce (a custom list order,
  a correction to a clean merge) is set in the form.
- The result column follows "keep workspace", "take live" and the merge
  result only.
- **BREAKING**: Rename `Resolution::Manual` to `Resolution::Merge` (backed
  by `merge`) and `FieldDecision::$manualValue` to
  `FieldDecision::$mergedValue`. A posted `decisions[<field>]=manual` is no
  longer accepted.

## Capabilities

### New Capabilities

### Modified Capabilities
- `conflict-resolution`: remove "Resolve by editing manually"; the dialog
  links to the record form for every record; chunk decisions and the result
  column no longer refer to a manual value.

## Impact

- `Resources/Private/Templates/Resolve.html`, `Resources/Public/JavaScript/merge-view.js`
- `Classes/Controller/ResolveController.php`, `Classes/Domain/Model/Resolution.php`,
  `Classes/Domain/Model/FieldDecision.php`, `Classes/Domain/Service/ConflictResolver.php`
- `Resources/Private/Language/locallang.xlf` (`dialog.choice.manual`, `dialog.stageHint`)
- `Tests/Functional/Controller/ResolveControllerTest.php`,
  `Tests/Functional/Domain/Service/ConflictResolverTest.php`
- Public PHP API of `Resolution` and `FieldDecision` (breaking).
