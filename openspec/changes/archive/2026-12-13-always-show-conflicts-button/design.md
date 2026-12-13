# Design

## Context

`AddConflictsButton` (a `ModifyButtonBarEvent` listener) adds a
`BadgeLinkButton` to the docheader of `workspaces_admin`. It returns early
in live (`ConflictingVersions::findFor()` yields no versions there) and when
the count is 0. `BadgeLinkButton` renders
`<a class="btn btn-sm btn-default">icon label <span class="badge">n</span></a>`;
it exists because core buttons in TYPO3 13.4 escape their label and offer
no badge. The conflicts view already renders an empty-state infobox when
it lists no version.

Core's top bar uses `badge badge-pill badge-warning` together with
`toolbar-item-badge` for counts (System Information).

## Goals / Non-Goals

**Goals:**
- Same entry point in every workspace, independent of the count.
- Badge look aligned with core's count badges.

**Non-Goals:**
- A top bar (`ToolbarItemInterface`) entry; it would need its own refresh
  after publishing and resolving.
- Showing the button in live.

## Decisions

### Live is detected explicitly, not through the count

With the `count === 0` guard gone, the listener needs its own live check:
it skips the button when the backend user's workspace is 0 or below.
Core sets the workspace to -99 when the user may use neither live nor any
workspace. Relying on `findFor()` returning `[]` would show a "0" in both
cases, claiming a check that never ran.

### Badge classes from the count

`BadgeLinkButton` renders `badge badge-pill` plus `badge-warning` when the
count is above 0, and `badge-default` at 0. The button decides the state
itself from the count it already holds; no separate setter, as there is
only one caller and two states.

```mermaid
flowchart LR
    A[workspaces_admin request] --> B{workspace = live?}
    B -- yes --> X[no button]
    B -- no --> C[count = findFor]
    C --> D{count > 0?}
    D -- yes --> W[badge-pill badge-warning]
    D -- no --> N[badge-pill badge-default]
```

Alternatives considered:
- `badge-danger` for blocked versions: stronger, but warning matches the
  core count badge the look is taken from.
- `badge-success` at 0: draws attention to a state that needs none.
- Hiding the badge at 0: loses the confirmation that nothing is blocked.
- `toolbar-item-badge`: positions the badge absolutely relative to a
  `.toolbar-item-link`; in the docheader it would float out of place.

### Manual check without a browser on the worktree

The web server serves the main checkout, not the implementation worktree,
so task 3.2 is checked without a browser: `WorkspacesModuleTest` covers the
warning pill in a workspace with conflicts, the neutral `0` pill in one
without, and no button in live. TYPO3 13.4's `backend.css` styles
`badge-pill`, `badge-default` and `badge-warning`.

## Risks / Trade-offs

- [The count is computed on every load of the workspaces module, now also
  when it is 0] → No new cost: the listener already computed it before
  deciding to skip the button.
