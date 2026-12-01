# conflict-detection Specification

## Purpose

Knows, for every workspace version of an existing live record, which fields
the workspace changed, what they held before, and whether live has changed
the same fields since, so that conflicts can be shown and publishing guarded.

## Requirements

### Requirement: Track fields changed by a workspace version
The system SHALL record, for each workspace version of an existing live
record, the fields the workspace changed together with the value each field
held before its first change in the workspace. System and bookkeeping fields
(identity, versioning, timestamps, sorting, translation bookkeeping) SHALL be
ignored.

#### Scenario: First change of a field in the workspace
- **GIVEN** live record A has field Y = "a" and no workspace version
- **WHEN** an editor in workspace W sets Y = "b" and saves
- **THEN** the version of A in W records Y as changed with original value "a"

#### Scenario: Later changes keep the original value
- **GIVEN** the version of A in W records Y as changed with original value "a"
- **WHEN** an editor in W sets Y = "c" and saves
- **THEN** the recorded original value of Y is still "a"

#### Scenario: Field set back to its original value
- **GIVEN** the version of A in W records Y as changed with original value "a"
- **WHEN** an editor in W sets Y back to "a"
- **THEN** Y is not treated as changed by the workspace

### Requirement: Tracking survives history cleanup
The recorded changed fields and original values SHALL remain available after
the record history they were taken from has been removed.

#### Scenario: History garbage collected
- **GIVEN** the version of A in W records Y as changed with original value "a"
- **WHEN** all history entries of the version are deleted
- **THEN** the version still records Y as changed with original value "a"

### Requirement: Determine field conflicts
A field SHALL be in conflict when the workspace changed it, the current live
value differs from the recorded original value, and the current live value
differs from the workspace value. The comparison SHALL use the current live
record, so live changes made without the TYPO3 DataHandler are detected too.

#### Scenario: Both sides changed the same field differently
- **GIVEN** the version of A in W changed Y from "a" to "b"
- **WHEN** live Y is changed to "c"
- **THEN** Y is in conflict

#### Scenario: Both sides made the same change
- **GIVEN** the version of A in W changed Y from "a" to "b"
- **WHEN** live Y is changed to "b"
- **THEN** Y is not in conflict

#### Scenario: Live changed a field the workspace did not change
- **GIVEN** the version of A in W changed only Y
- **WHEN** live field Z is changed
- **THEN** Z is not in conflict

#### Scenario: Live changed by a direct database update
- **GIVEN** the version of A in W changed Y from "a" to "b"
- **WHEN** live Y is set to "c" by an SQL update and the conflict state is recomputed
- **THEN** Y is in conflict

### Requirement: Detect live changes to relation fields the workspace did not change
A relation field (inline, file, MM) that the workspace did not change SHALL be
in conflict when its live value differs from the workspace value, because the
live change cannot be carried into the version. Relation values SHALL be
compared by the records they relate to, not by the number of relations.

#### Scenario: Category added on live
- **GIVEN** the version of A in W did not change the categories of A
- **WHEN** a category is added to A on live
- **THEN** the categories field of the version is in conflict

#### Scenario: Category replaced on live
- **GIVEN** A has category 1 and the version of A in W did not change the categories
- **WHEN** category 1 is replaced by category 2 on live
- **THEN** the categories field of the version is in conflict

#### Scenario: Category replaced in the workspace
- **GIVEN** A has category 1
- **WHEN** an editor in W replaces category 1 by category 2
- **THEN** the version of A in W records the categories as changed with the original category 1

### Requirement: Mark versions with unknown changes as unverifiable
A version whose changed fields cannot be determined SHALL be marked
unverifiable. A version without history whose values equal the live record
SHALL be treated as having no changes.

#### Scenario: Pre-existing version without history and differing values
- **GIVEN** a version of A in W created before the extension was installed
- **AND** its history has been removed and its field Y differs from live
- **WHEN** its conflict state is computed
- **THEN** the version is marked unverifiable

#### Scenario: Pre-existing version with history
- **GIVEN** a version of A in W created before the extension was installed
- **AND** its history records the change of Y from "a" to "b"
- **WHEN** its conflict state is computed
- **THEN** the version records Y as changed with original value "a"

### Requirement: Keep conflict state current
The conflict state of a version SHALL be updated when the version is saved
in its workspace, when its live record is saved, and when another version of
the same live record is published. Only versions of existing live records
SHALL have a conflict state; new and deleted records SHALL have none.

#### Scenario: Live record saved
- **GIVEN** the version of A in W changed Y from "a" to "b"
- **WHEN** an editor in live saves A with Y = "c"
- **THEN** the version of A in W shows Y in conflict without running any command

#### Scenario: Other workspace published
- **GIVEN** versions of A exist in workspaces W1 and W2, both changing Y differently
- **WHEN** the version in W1 is published
- **THEN** the version of A in W2 shows Y in conflict

#### Scenario: Live record has no conflict state
- **WHEN** a version of A is published
- **THEN** the live record A carries no conflict state

### Requirement: Recompute conflict state from the command line
The system SHALL provide a CLI command that recomputes the conflict state of
all workspace versions, optionally limited to one workspace, and reports the
number of conflicting and unverifiable versions.

#### Scenario: Recompute all versions
- **GIVEN** two versions with a conflict and one unverifiable version
- **WHEN** the recompute command runs
- **THEN** it reports 2 conflicting and 1 unverifiable version

#### Scenario: Limit to one workspace
- **GIVEN** conflicting versions in workspaces W1 and W2
- **WHEN** the recompute command runs for W1
- **THEN** only versions in W1 are recomputed and reported
