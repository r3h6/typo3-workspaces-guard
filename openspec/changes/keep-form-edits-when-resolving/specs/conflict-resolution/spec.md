## MODIFIED Requirements

### Requirement: Edit values in the record form
The resolve dialog SHALL decide between the workspace value, the live value
and the merge result, and SHALL NOT offer to edit a field as a whole value.
A dialog the user may resolve SHALL link once to the record form of the
version, where any other value is set, unless it was opened from that
record form. Following the link SHALL close the dialog and open the record
form in the backend's content area; closing the record form SHALL return to
the view the dialog was opened from.

#### Scenario: No whole-value editing
- **GIVEN** the version of A in W has conflicts in the text field X, the list field Y and the select field Z
- **WHEN** the user opens the resolve dialog for the version
- **THEN** none of X, Y and Z offers to edit the field as a whole value
- **AND** the dialog links once to the record form of A in W

#### Scenario: Correcting a clean merge
- **GIVEN** the header merge result is "One pear a day" without conflict
- **WHEN** the user wants the header "One pear a day keeps"
- **THEN** the dialog offers no way to enter it and the user follows the link to the record form

#### Scenario: Read-only dialog
- **GIVEN** a user working in W2 opens the resolve dialog for a version in W1
- **WHEN** the dialog is shown read-only
- **THEN** it does not link to the record form

#### Scenario: Following the link to the record form
- **GIVEN** the user opened the resolve dialog for the version of A in W from the conflicts view
- **WHEN** the user follows the link to the record form
- **THEN** the dialog closes and the record form of A in W opens in the content area, with the backend's module menu and top bar still shown
- **AND** closing the record form shows the conflicts view again

#### Scenario: Content area keeps its page
- **GIVEN** the content area shows a record form with unsaved changes and the user saved a decision in the resolve dialog
- **WHEN** the user follows the link to the record form and chooses to keep editing the unsaved form
- **THEN** the dialog stays open
- **AND** closing the dialog reloads the content area

#### Scenario: Opened from the record form
- **GIVEN** the user edits A in W and Y of the version is in conflict
- **WHEN** the user opens the resolve dialog with the control of Y
- **THEN** the dialog does not link to the record form

### Requirement: Open the dialog for a single field from the record form
When editing a version in its workspace, each conflicting field SHALL show a
control that opens the resolve dialog limited to that field. Fields without
conflict SHALL show no such control. When the form has unsaved changes, the
control SHALL ask to save them first and SHALL open the dialog for the field
only after the form was saved; cancelling SHALL keep the form unchanged.

#### Scenario: Field control
- **GIVEN** the version of A in W has a conflict in Y but not in Z
- **WHEN** the user edits A in W
- **THEN** Y shows the control, Z does not
- **AND** the control opens the resolve dialog showing only Y

#### Scenario: Unsaved changes are saved first
- **GIVEN** the user edits A in W, Y is in conflict and the user changed Z without saving
- **WHEN** the user uses the control of Y and confirms saving
- **THEN** the form is saved with the new Z
- **AND** the resolve dialog for Y opens once the form is shown again, if Y is still in conflict

#### Scenario: Saving first is cancelled
- **GIVEN** the user edits A in W, Y is in conflict and the user changed Z without saving
- **WHEN** the user uses the control of Y and cancels
- **THEN** no dialog opens and the form still shows the unsaved Z

## ADDED Requirements

### Requirement: Refresh the opener only after a saved decision
Closing the resolve dialog SHALL refresh the view it was opened from only
when a decision was saved in the dialog, or was submitted and its response
is not shown yet. Closing a dialog in which nothing was saved, or in which
saving was rejected, SHALL leave the view as it is.

#### Scenario: Closing without a decision
- **GIVEN** the user edits A in W and Y is in conflict
- **WHEN** the user opens the resolve dialog with the control of Y and closes it without saving a decision
- **THEN** the record form is not reloaded

#### Scenario: Closing after a saved decision
- **GIVEN** the user opened the resolve dialog from the conflicts view
- **WHEN** the user saves a decision and closes the dialog
- **THEN** the conflicts view is refreshed

#### Scenario: Closing while a decision is being saved
- **GIVEN** the user edits A in W and Y is in conflict
- **WHEN** the user submits a decision for Y and closes the dialog before the response is shown
- **THEN** the record form is reloaded

#### Scenario: Closing after a rejected decision
- **GIVEN** the user opened the resolve dialog and the live value changed while deciding
- **WHEN** saving the decision is rejected and the user closes the dialog
- **THEN** the view the dialog was opened from is not refreshed
