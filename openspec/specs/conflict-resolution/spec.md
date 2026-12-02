# conflict-resolution Specification

## Purpose

Lets backend users find workspace versions that cannot be published because
of conflicts or unknown changes, and resolve them field by field so they can
be published.

## Requirements

### Requirement: Overview of conflicting versions
A backend module SHALL list every conflicting or unverifiable version in the
workspaces the user has access to, showing the record, the workspace and the
affected fields, and SHALL open the resolve dialog for a listed version.

#### Scenario: Listing respects workspace access
- **GIVEN** conflicting versions in workspaces W1 and W2
- **AND** the user has access to W1 only
- **WHEN** the user opens the overview module
- **THEN** only the version in W1 is listed

### Requirement: Show conflicting fields side by side
The resolve dialog SHALL show, for each conflicting field of a version, the
original value, the current live value and the workspace value. Text fields
SHALL be shown in the merge view instead; all other fields, and text fields
whose value is not valid UTF-8, SHALL show the three values side by side.

#### Scenario: Dialog content
- **GIVEN** the version of A in W changed Y from "a" to "b" and live Y is "c"
- **WHEN** the user opens the resolve dialog for the version
- **THEN** field Y is shown with original "a", live "c" and workspace "b"

#### Scenario: Text field in the merge view
- **GIVEN** the version of A in W has a conflict in the text field Y and in the select field Z
- **WHEN** the user opens the resolve dialog for the version
- **THEN** Y is shown in the merge view and Z with its three values side by side

#### Scenario: Text field not valid UTF-8
- **GIVEN** the version of A in W has a conflict in the text field Y and the value of Y holds Latin-1 bytes
- **WHEN** the user opens the resolve dialog for the version
- **THEN** Y is shown with its three values side by side

### Requirement: Resolve by taking the live value
Choosing "take live" for a field SHALL set the version's field to the current
live value and remove the conflict of that field. Inline and file fields SHALL
offer only "keep workspace" and a link to edit the record, because their
content lives in child records that are resolved on their own versions.

#### Scenario: Take live
- **GIVEN** field Y of the version of A in W is in conflict with live Y = "c"
- **WHEN** the user resolves Y with "take live"
- **THEN** the version has Y = "c" and Y is not in conflict

### Requirement: Resolve by keeping the workspace value
Choosing "keep workspace" for a field SHALL leave the version's field
unchanged and remove the conflict of that field until live changes the field
again.

#### Scenario: Keep workspace
- **GIVEN** field Y of the version of A in W is in conflict, workspace "b", live "c"
- **WHEN** the user resolves Y with "keep workspace"
- **THEN** the version keeps Y = "b" and Y is not in conflict

#### Scenario: Live changes again after resolving
- **GIVEN** field Y was resolved with "keep workspace" while live Y was "c"
- **WHEN** live Y is changed to "d"
- **THEN** Y is in conflict again

### Requirement: Resolve by editing manually
Choosing "edit manually" for a field SHALL set the version's field to the
value the user entered and remove the conflict of that field.

#### Scenario: Manual value
- **GIVEN** field Y of the version of A in W is in conflict
- **WHEN** the user resolves Y by entering "e"
- **THEN** the version has Y = "e" and Y is not in conflict

### Requirement: Reject decisions on an outdated live value
The dialog SHALL post, for every field, which live value it showed. Saving
SHALL reject the decisions when the live value of a decided field changed
since, save nothing, and show the dialog again with the current values.

#### Scenario: Live changes while deciding
- **GIVEN** the dialog shows field Y with live Y = "c"
- **WHEN** live Y is changed to "d" and the user then saves a decision for Y
- **THEN** the version is unchanged, Y stays in conflict and the dialog shows live Y = "d"

### Requirement: Resolving content restarts the review
Resolving that changes the version's content SHALL be saved as a regular edit
in the workspace, which records history and resets the stage to editing.
Resolving with "keep workspace" only SHALL NOT change the stage.

#### Scenario: Stage after resolving
- **GIVEN** the version of A in W is in the publish stage with conflicts in Y and Z
- **WHEN** the user resolves Y with "take live" and Z with "keep workspace"
- **THEN** the version is in the editing stage

#### Scenario: Stage kept
- **GIVEN** the version of A in W is in the publish stage with a conflict in Y
- **WHEN** the user resolves Y with "keep workspace"
- **THEN** the version is still in the publish stage

### Requirement: Resolve unverifiable versions
For an unverifiable version the resolve dialog SHALL show every field where
the version differs from live and let the user decide for each whether the
workspace value is kept or the live value is taken. Afterwards the version
SHALL no longer be unverifiable.

#### Scenario: Deciding all differing fields
- **GIVEN** the version of A in W is unverifiable and differs from live in Y and Z
- **WHEN** the user keeps the workspace value of Y and takes the live value of Z
- **THEN** the version is not unverifiable, Y is a workspace change and Z equals live

### Requirement: Open the dialog from the record context menu
The context menu of a record SHALL offer to resolve conflicts when the
record's version in the user's current workspace is conflicting or
unverifiable, and SHALL NOT offer it otherwise.

#### Scenario: Context menu item
- **GIVEN** the user works in W, where A has a conflicting version and B a version without conflict
- **WHEN** the user opens the context menu of A and of B
- **THEN** only the menu of A offers to resolve conflicts

### Requirement: Open the dialog for a single field from the record form
When editing a version in its workspace, each conflicting field SHALL show a
control that opens the resolve dialog limited to that field. Fields without
conflict SHALL show no such control.

#### Scenario: Field control
- **GIVEN** the version of A in W has a conflict in Y but not in Z
- **WHEN** the user edits A in W
- **THEN** Y shows the control, Z does not
- **AND** the control opens the resolve dialog showing only Y

### Requirement: Resolving requires edit access in the workspace
Only a user who is in the version's workspace and may edit the record SHALL
resolve its conflicts. Other users SHALL see the dialog read-only with a hint
why.

#### Scenario: User in another workspace
- **GIVEN** the version of A in W1 has a conflict
- **WHEN** a user working in W2 opens the resolve dialog from the overview module
- **THEN** the dialog is read-only and says resolving requires switching to W1

### Requirement: Merge view for text fields
The merge view SHALL show a text field in three columns: the workspace value,
the result and the live value. It SHALL mark in the workspace and live
columns what each side changed compared to the original value.

#### Scenario: Changes marked per side
- **GIVEN** the original Y is "one two three", workspace Y is "one 2 three" and live Y is "one two 3"
- **WHEN** the user opens the merge view of Y
- **THEN** the workspace column marks "2" as changed and the live column marks "3" as changed

### Requirement: Pre-fill changes that do not overlap
The merge view SHALL pre-fill the result with the original value, the
workspace changes and the live changes that do not overlap. Changes of both
sides to the same part of the text SHALL become a conflict chunk. Merging
SHALL never split an HTML tag.

#### Scenario: Non-overlapping changes merged
- **GIVEN** the original Y is "one two three", workspace Y is "one 2 three" and live Y is "one two 3"
- **WHEN** the user opens the merge view of Y
- **THEN** the result is "one 2 3" and Y has no conflict chunk

#### Scenario: Overlapping changes
- **GIVEN** the original Y is "one two three", workspace Y is "one 2 three" and live Y is "one zwei three"
- **WHEN** the user opens the merge view of Y
- **THEN** Y has one conflict chunk with workspace "2" and live "zwei"

#### Scenario: Same change on both sides
- **GIVEN** the original Y is "one two", workspace Y and live Y are both "one 2"
- **WHEN** the user opens the merge view of Y
- **THEN** the result is "one 2" and Y has no conflict chunk

#### Scenario: HTML tags kept whole
- **GIVEN** the original Y is `<p>Hello</p>`, workspace Y is `<p class="lead">Hello</p>` and live Y is `<p>Hello world</p>`
- **WHEN** the user opens the merge view of Y
- **THEN** the result is `<p class="lead">Hello world</p>`

### Requirement: Decide conflict chunks
For each conflict chunk the user SHALL choose to take the workspace text, the
live text, both, or to edit the chunk. Saving the merge result SHALL resolve
the field like a manual value.

#### Scenario: Chunk decisions saved
- **GIVEN** Y has one conflict chunk with workspace "2" and live "zwei" in "one _ three"
- **WHEN** the user takes both and saves
- **THEN** the version has Y = "one 2zwei three" and Y is not in conflict

#### Scenario: Chunk edited
- **GIVEN** Y has one conflict chunk with workspace "2" and live "zwei" in "one _ three"
- **WHEN** the user edits the chunk to "two" and saves
- **THEN** the version has Y = "one two three" and Y is not in conflict

### Requirement: Undecided conflict chunks block the merge result
The merge result of a field SHALL be saved only when every conflict chunk of
that field is decided. The user SHALL still be able to keep the workspace
value or take the live value of the whole field.

#### Scenario: Undecided chunk
- **GIVEN** Y has two conflict chunks and the user decided only one
- **WHEN** the user looks at the decisions of Y
- **THEN** saving the merge result of Y is not possible
- **AND** "keep workspace" and "take live" for Y are still possible

### Requirement: Merge view without original value
For an unverifiable version, or when the original value of a field is
unknown, the merge view SHALL compare the workspace value with the live value
only. Every difference SHALL be a conflict chunk and nothing SHALL be
pre-filled from either side.

#### Scenario: Unverifiable version
- **GIVEN** the version of A in W is unverifiable, workspace Y is "one 2 three" and live Y is "one two 3"
- **WHEN** the user opens the merge view of Y
- **THEN** Y has two conflict chunks: workspace "2" against live "two", and workspace "three" against live "3"
