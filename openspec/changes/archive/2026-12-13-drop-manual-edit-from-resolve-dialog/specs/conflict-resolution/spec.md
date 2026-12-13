# Spec Delta

## ADDED Requirements

### Requirement: Edit values in the record form
The resolve dialog SHALL decide between the workspace value, the live value
and the merge result, and SHALL NOT offer to edit a field as a whole value.
A dialog the user may resolve SHALL link once to the record form of the
version, where any other value is set.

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

### Requirement: Result column shows the chosen value
The result column of every field SHALL show the value the field gets with
the current decision: the workspace value for "keep workspace", the live
value for "take live", or the merge result. Without a decision it SHALL
show the pre-filled merge result where the field has one, and otherwise
that no decision is made.

#### Scenario: Taking live
- **GIVEN** the select field Z has workspace "Left" and live "Right"
- **WHEN** the user chooses "take live" for Z
- **THEN** the result column of Z shows "Right"

#### Scenario: Undecided field without merge
- **GIVEN** the select field Z has workspace "Left" and live "Right" and no decision
- **WHEN** the user looks at the result column of Z
- **THEN** it shows that Z is not decided yet

## MODIFIED Requirements

### Requirement: Resolve by taking the live value
Choosing "take live" for a field SHALL set the version's field to the current
live value and remove the conflict of that field. Inline and file fields SHALL
offer only "keep workspace", because their content lives in child records
that are resolved on their own versions or in the record form.

#### Scenario: Take live
- **GIVEN** field Y of the version of A in W is in conflict with live Y = "c"
- **WHEN** the user resolves Y with "take live"
- **THEN** the version has Y = "c" and Y is not in conflict

#### Scenario: Inline field
- **GIVEN** the version of A in W has a conflict in an inline field
- **WHEN** the user opens the resolve dialog for the version
- **THEN** the inline field offers only "keep workspace"

### Requirement: Decide conflict chunks
For each conflict chunk the user SHALL choose to take the workspace text, the
live text, both, or to edit the chunk. Saving the merge result SHALL set the
version's field to the merged text with every chunk decision applied and
remove the conflict of that field.

#### Scenario: Chunk decisions saved
- **GIVEN** Y has one conflict chunk with workspace "2" and live "zwei" in "one _ three"
- **WHEN** the user takes both and saves
- **THEN** the version has Y = "one 2zwei three" and Y is not in conflict

#### Scenario: Chunk edited
- **GIVEN** Y has one conflict chunk with workspace "2" and live "zwei" in "one _ three"
- **WHEN** the user edits the chunk to "two" and saves
- **THEN** the version has Y = "one two three" and Y is not in conflict

## REMOVED Requirements

### Requirement: Resolve by editing manually
**Reason**: The whole-value textarea duplicated the record form badly (raw
HTML for rich text, free text for selects and relations) and discarded the
chunk decisions of a merged field. Conflicts are edited per chunk in the
merge view.
**Migration**: Edit the value in the record form through the dialog's link,
before or after deciding the field.

### Requirement: Result column follows the decision
**Reason**: Replaced by "Result column shows the chosen value", which no
longer knows a manual value.
**Migration**: None; the result column follows "keep workspace", "take
live" and the merge result as before.
