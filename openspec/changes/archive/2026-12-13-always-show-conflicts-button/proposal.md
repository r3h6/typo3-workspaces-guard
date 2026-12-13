# Proposal

## Why

The "Conflicts" button in the workspaces module appears only while the
current workspace has blocked versions. Editors cannot tell whether the
check ran and found nothing or whether the button is missing, and the
entry point moves around in the docheader. The count is also a neutral
grey badge that looks the same as a tag and does not stand out when
publishing is blocked.

## What Changes

- The "Conflicts" button is shown in every workspace, also when the
  current workspace has no conflicting or unverifiable version; it then
  shows the count 0 and opens the conflicts view with its empty message.
- In live the button stays hidden, as before. It is also hidden when the
  user may use neither live nor any workspace (workspace -99).
- The count badge takes the pill shape that core uses for counts in the
  top bar. It is neutral (grey) at 0 and highlighted as a warning when
  at least one version is blocked.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `conflict-resolution`: the requirement "Conflict count in the workspaces
  module" is replaced by "Conflicts control in every workspace", which
  shows the control in a workspace without conflicts too, distinguishes
  a count of 0 from a count above 0 and hides it in live and without
  workspace access.

## Impact

- `Classes/EventListener/AddConflictsButton.php`: no longer skips the
  button when the count is 0; it skips it when the backend user's
  workspace is 0 or below.
- `Classes/Backend/Button/BadgeLinkButton.php`: renders the badge as a
  pill with a state that depends on the count.
- `Tests/Functional/Backend/WorkspacesModuleTest.php` and
  `Tests/Unit/Backend/Button/BadgeLinkButtonTest.php`: adjusted
  assertions, no new test methods.
- `README.md`, section "Resolving conflicts": the button no longer
  depends on blocked versions.
