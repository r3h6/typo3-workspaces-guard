# Spec Delta

## MODIFIED Requirements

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

## ADDED Requirements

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
