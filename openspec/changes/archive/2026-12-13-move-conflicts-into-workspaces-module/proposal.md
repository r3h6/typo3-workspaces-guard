# Proposal

## Why

Editors work with workspaces in the core module Web > Workspaces. Our own
module "Workspace conflicts" sits next to it in the module menu and is easy
to overlook, so blocked versions go unnoticed until a publish fails. The
conflicts belong where the editor reviews and publishes: in the workspaces
module, with a count that shows at a glance whether anything is blocked.

## What Changes

- **BREAKING** Remove the backend module `web_workspacesguard` ("Workspace
  conflicts") and its module menu entry.
- Add a "Conflicts" button with a count badge to the docheader of the core
  workspaces module. It appears only in a workspace (not in live) and only
  when the current workspace has at least one conflicting or unverifiable
  version the user may see.
- The button opens a conflicts view that is a route of the core workspaces
  module: the module menu keeps "Workspaces" selected and the page tree
  stays. The view lists the blocked versions and opens the resolve dialog
  for each, as the removed module did.
- The conflicts view has a back button to the workspaces module that keeps
  the selected page.
- The list and the count cover only the user's current workspace instead
  of every accessible workspace.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `conflict-resolution`: the overview of conflicting versions moves from an
  own module into the workspaces module, gets a count badge and a back
  button, and is limited to the current workspace. The read-only scenario
  for a user in another workspace no longer starts from the overview.

## Impact

- `Configuration/Backend/Modules.php`, the module labels
  (`locallang_mod.xlf`) and the module icon are removed.
- New PSR-14 listeners for `BeforeModuleCreationEvent` (adds the route to
  `workspaces_admin`) and `ModifyButtonBarEvent` (adds the button).
- `OverviewController` and `Overview.html` become the conflicts view of the
  new route.
- `ConflictingVersions::findFor()` returns the versions of the current
  workspace only; its functional test changes accordingly.
- README section "Resolving conflicts" describes the new entry point.
