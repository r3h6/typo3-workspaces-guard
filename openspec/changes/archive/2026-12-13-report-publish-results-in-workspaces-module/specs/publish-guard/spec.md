# Spec Delta

## MODIFIED Requirements

### Requirement: Block publishing of conflicting versions
A version with at least one field in conflict SHALL NOT be published unless
its workspace allows publishing over conflicts. The live record and the
version SHALL stay unchanged.

#### Scenario: Conflict blocks publish
- **GIVEN** field Y of the version of A in W is in conflict
- **AND** W does not allow publishing over conflicts
- **WHEN** a user publishes the version
- **THEN** live A is unchanged and the version stays in W

### Requirement: Block publishing of unverifiable versions
A version marked unverifiable SHALL NOT be published unless its workspace
allows publishing over conflicts.

#### Scenario: Unverifiable version
- **GIVEN** the version of A in W is unverifiable
- **AND** W does not allow publishing over conflicts
- **WHEN** a user publishes the version
- **THEN** live A is unchanged and the version stays in W

### Requirement: Report blocked publishing
For each blocked record the system SHALL write a log entry that names the
record, the workspace and the conflicting fields, or states that the version
is unverifiable. A blocked record SHALL NOT be reported to the caller as a
DataHandler error. The publishing user SHALL be told in the summary of
publish results.

#### Scenario: Message after blocked publish
- **GIVEN** field Y of the version of A in W is in conflict
- **WHEN** a user publishes the version from the backend
- **THEN** a log entry for A records the blocked publish with W and field Y
- **AND** the publish reports no DataHandler error
- **AND** the summary of publish results names A as not published

## ADDED Requirements

### Requirement: Allow publishing over conflicts per workspace
A workspace SHALL have an option to allow publishing over conflicts. It is
off by default. When it is on, no version of the workspace is blocked: in
conflicting fields the workspace value is published, untouched fields keep
their live value, and unverifiable versions are published with all their
values.

#### Scenario: Option is off by default
- **WHEN** a workspace is created
- **THEN** it does not allow publishing over conflicts

#### Scenario: Conflict is published over live
- **GIVEN** W allows publishing over conflicts
- **AND** field Y of the version of A in W is in conflict and live field Z was changed after the version was created
- **WHEN** the version is published
- **THEN** live A has the workspace value of Y and the live value of Z

#### Scenario: Unverifiable version is published
- **GIVEN** W allows publishing over conflicts
- **AND** the version of A in W is unverifiable
- **WHEN** the version is published
- **THEN** live A has all values of the version

#### Scenario: Dependent records are published together
- **GIVEN** W allows publishing over conflicts
- **AND** content element C with inline child I, both versioned in W, and I has a conflict
- **WHEN** the whole workspace is published
- **THEN** C and I are published

### Requirement: Log publishing over conflicts
Each version published over conflicts or with unknown changes SHALL get a
warning log entry that names the record, the workspace and the overwritten
fields, or states that its changes were unknown.

#### Scenario: Warning after publishing over a conflict
- **GIVEN** W allows publishing over conflicts and field Y of the version of A in W is in conflict
- **WHEN** the version is published
- **THEN** a warning log entry for A names W and field Y

### Requirement: Summarize publish results in the workspaces module
After a publish action in the workspaces module, the publishing user SHALL see
one summary of the records not published and of the records published over
conflicts or with unknown changes, before or as the record list reloads. It
SHALL name each record and its workspace and link to the conflicts view
when a record was not published. No summary is shown when nothing was
blocked or overridden.

#### Scenario: Publishing a selection with blocked records
- **GIVEN** the selection holds A and B with conflicts and an unrelated D without
- **WHEN** the user publishes the selection in the workspaces module
- **THEN** one notification names A and B as not published and links to the conflicts view
- **AND** D is published

#### Scenario: Publishing over conflicts
- **GIVEN** W allows publishing over conflicts and A has a conflict
- **WHEN** the user publishes A in the workspaces module
- **THEN** one warning notification names A as published over conflicts

#### Scenario: Summary is shown once
- **GIVEN** the summary of a publish was shown
- **WHEN** the record list reloads again
- **THEN** no summary is shown

#### Scenario: Publish from another backend view
- **GIVEN** A was blocked while publishing from the workspace preview
- **WHEN** the user next opens the workspaces module
- **THEN** the summary names A as not published

#### Scenario: Clean publish
- **GIVEN** no record of the publish is blocked or in conflict
- **WHEN** the user publishes in the workspaces module
- **THEN** no summary is shown

### Requirement: Publish the whole workspace completely
Publishing the whole workspace from the workspaces module SHALL process every
record of the workspace, also when some of them are blocked.

#### Scenario: Blocked record in the first batch
- **GIVEN** W holds more versions than the module publishes in one batch, and one in the first batch has a conflict
- **WHEN** the user publishes the whole workspace
- **THEN** every other version is published and the blocked one stays in W
