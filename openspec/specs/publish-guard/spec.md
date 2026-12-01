# publish-guard Specification

## Purpose

Prevents publishing a workspace version from silently overwriting changes
made on live: untouched fields keep their live value, and versions with
conflicts or unknown changes are not published.

## Requirements

### Requirement: Keep live values of fields the workspace did not change
When a version is published, every non-relation field the workspace did not
change SHALL end up with its current live value, not with the value the
version copied when it was created.

#### Scenario: Live edit of an untouched field survives
- **GIVEN** the version of A in W changed only Y
- **AND** live field Z was changed from "a" to "c" after the version was created
- **WHEN** the version is published
- **THEN** live A has the workspace value of Y and Z = "c"

### Requirement: Keeping live values does not change the stage
Carrying live values into a version during publishing SHALL NOT change the
version's stage, so publishing in workspaces that only allow publishing from
the publish stage still works.

#### Scenario: Workspace allows publishing only from the publish stage
- **GIVEN** workspace W allows publishing only in the publish stage
- **AND** the version of A is in the publish stage and live changed an untouched field
- **WHEN** the version is published
- **THEN** the version is published and the live change is kept

### Requirement: Block publishing of conflicting versions
A version with at least one field in conflict SHALL NOT be published. The live
record and the version SHALL stay unchanged.

#### Scenario: Conflict blocks publish
- **GIVEN** field Y of the version of A in W is in conflict
- **WHEN** a user publishes the version
- **THEN** live A is unchanged and the version stays in W

### Requirement: Block publishing of unverifiable versions
A version marked unverifiable SHALL NOT be published.

#### Scenario: Unverifiable version
- **GIVEN** the version of A in W is unverifiable
- **WHEN** a user publishes the version
- **THEN** live A is unchanged and the version stays in W

### Requirement: Block dependent records together
When a blocked version belongs to a group of records that are published
together (for example a parent and its inline children), no record of that
group SHALL be published. Unrelated records in the same publish action SHALL
still be published.

#### Scenario: Conflicting inline child
- **GIVEN** content element C with inline child I, both versioned in W, and I has a conflict
- **AND** an unrelated content element D is versioned in W without conflict
- **WHEN** the whole workspace is published
- **THEN** neither C nor I is published, and D is published

### Requirement: Check conflicts at publish time
The guard SHALL determine conflicts from the current state of the records at
the moment of publishing, not from previously stored conflict state.

#### Scenario: Live changed without DataHandler just before publish
- **GIVEN** the version of A in W changed Y from "a" to "b" and shows no conflict
- **WHEN** live Y is set to "c" by an SQL update and the version is published right after
- **THEN** the publish of A is blocked

### Requirement: Guard every publish path
The guard SHALL apply to every publish performed through the TYPO3
DataHandler, including publishing from the workspace module, stage actions and
the scheduled auto-publish command.

#### Scenario: Auto-publish
- **GIVEN** workspace W has a publish date and the version of A in W has a conflict
- **WHEN** the auto-publish command runs
- **THEN** A is not published and the block is logged

### Requirement: Report blocked publishing
For each blocked record the system SHALL write a log entry and show a message
to the publishing user that names the record, the workspace and the
conflicting fields, or states that the version is unverifiable.

#### Scenario: Message after blocked publish
- **GIVEN** field Y of the version of A in W is in conflict
- **WHEN** a user publishes the version from the backend
- **THEN** the user sees a message naming A, W and field Y
- **AND** a log entry for A records the blocked publish
