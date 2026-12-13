# Spec Delta

## MODIFIED Requirements

### Requirement: Overview of conflicting versions
The workspaces module SHALL offer a conflicts view that lists every
conflicting or unverifiable version in the user's current workspace that the
user may see, showing the record, the workspace and the affected fields, and
SHALL open the resolve dialog for a listed version. The view SHALL offer a
way back to the workspaces module that keeps the selected page.

#### Scenario: Listing respects workspace access
- **GIVEN** conflicting versions in workspaces W1 and W2
- **AND** the user has access to both and works in W1
- **WHEN** the user opens the conflicts view
- **THEN** only the version in W1 is listed

#### Scenario: Listing respects record access
- **GIVEN** the user works in W, where A and B have conflicting versions
- **AND** the user may not see the page of B
- **WHEN** the user opens the conflicts view
- **THEN** only the version of A is listed

#### Scenario: Back to the workspaces module
- **GIVEN** the user opened the conflicts view from the workspaces module on page P
- **WHEN** the user goes back
- **THEN** the workspaces module shows page P

### Requirement: Resolving requires edit access in the workspace
Only a user who is in the version's workspace and may edit the record SHALL
resolve its conflicts. Other users SHALL see the dialog read-only with a hint
why.

#### Scenario: User in another workspace
- **GIVEN** the version of A in W1 has a conflict
- **WHEN** a user working in W2 opens the resolve dialog of that version
- **THEN** the dialog is read-only and says resolving requires switching to W1

## ADDED Requirements

### Requirement: Conflict count in the workspaces module
The workspaces module SHALL show a control that opens the conflicts view and
shows how many versions the view lists. The control SHALL NOT appear when
the user works in live or when the view would list no version.

#### Scenario: Workspace with conflicts
- **GIVEN** the user works in W, where the conflicts view would list 3 versions
- **WHEN** the user opens the workspaces module
- **THEN** it shows the control with the count 3
- **AND** the control opens the conflicts view

#### Scenario: No control without conflicts
- **GIVEN** the user works in W, where no version is conflicting or unverifiable
- **WHEN** the user opens the workspaces module
- **THEN** it shows no conflicts control

#### Scenario: No control in live
- **GIVEN** the user works in live
- **WHEN** the user opens the workspaces module
- **THEN** it shows no conflicts control

### Requirement: No separate conflicts module
The extension SHALL NOT add a backend module of its own to the module menu.

#### Scenario: Module menu
- **WHEN** a user opens the backend
- **THEN** the module menu contains no "Workspace conflicts" module
