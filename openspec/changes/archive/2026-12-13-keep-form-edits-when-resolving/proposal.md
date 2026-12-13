## Why

Resolving a field from the record form loses the editor's unsaved changes on
other fields: closing the resolve dialog always reloads the opener. The
reload happens even when nothing was resolved, and the dialog offers a link
to the record form although the user is already in it. Elsewhere that
link replaces the whole backend with the form, and closing the form does
not lead back to where the user came from. Resolving also
compares against the saved values, so an unsaved edit of the field to
resolve is invisible to the dialog.

## What Changes

- Opening the dialog from a field control of a record form with unsaved
  changes asks the user to save first; saving reopens the dialog for that
  field once the form is shown again. Cancelling keeps the form as it is.
- Closing the resolve dialog refreshes the opener only when a decision was
  saved in it. This applies to every opener: the conflicts view, the record
  context menu and the record form.
- The resolve dialog opened from a field control of the record form no
  longer links to the record form.
- The link to the record form opens the form in the backend's content area
  and closes the dialog. Closing the form returns to the view the dialog
  was opened from.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `conflict-resolution`: the field control protects unsaved form changes,
  the dialog refreshes its opener only after a saved decision, and the
  link to the record form is left out when the dialog is opened from it.
  Elsewhere the link opens the form in the content area and returns to
  the opener.

## Impact

- `Resources/Public/JavaScript/resolve-dialog.js`: refresh only after a
  saved or still submitted decision, skipped when the modal was left for
  the record form.
- `Resources/Public/JavaScript/field-control.js` (new): unsaved-changes
  check before opening from a field control, reopening after the save.
- `Resources/Public/JavaScript/edit-record-link.js` (new): opens the
  record form link in the content area with the opener as return URL.
- `Resources/Private/Templates/Resolve.html` and `ResolveController`: a
  marker for a saved decision, no record form link for the single-field
  dialog.
- `Classes/Form/ConflictFieldWizard.php`: data the control needs to
  reopen the dialog after the save.
- Language labels for the save-first confirmation.
