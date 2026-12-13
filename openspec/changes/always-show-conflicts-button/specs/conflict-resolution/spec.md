# Spec Delta

## ADDED Requirements

### Requirement: Conflicts control in every workspace
The workspaces module SHALL show a control in every workspace that opens
the conflicts view and shows how many versions the view lists, also when
that count is 0. A count above 0 SHALL be highlighted as a warning; a
count of 0 SHALL be shown neutral. The control SHALL NOT appear when the
user works in live or has access to no workspace at all.

#### Scenario: Workspace with conflicts
- **GIVEN** the user works in W, where the conflicts view would list 3 versions
- **WHEN** the user opens the workspaces module
- **THEN** it shows the control with the count 3, highlighted as a warning
- **AND** the control opens the conflicts view

#### Scenario: Workspace without conflicts
- **GIVEN** the user works in W, where no version is conflicting or unverifiable
- **WHEN** the user opens the workspaces module
- **THEN** it shows the control with the count 0, shown neutral
- **AND** the control opens the conflicts view, which reports that no version is blocked

#### Scenario: No control in live
- **GIVEN** the user works in live
- **WHEN** the user opens the workspaces module
- **THEN** it shows no conflicts control

#### Scenario: No control without workspace access
- **GIVEN** the user may use neither live nor any workspace
- **WHEN** the user opens the workspaces module
- **THEN** it shows no conflicts control

## REMOVED Requirements

### Requirement: Conflict count in the workspaces module
**Reason**: The control no longer disappears when the workspace has no
blocked version; replaced by "Conflicts control in every workspace".
**Migration**: None; the control now also shows a count of 0.
