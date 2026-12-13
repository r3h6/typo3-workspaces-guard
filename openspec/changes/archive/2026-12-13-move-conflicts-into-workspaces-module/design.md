# Design

## Context

The core workspaces module `workspaces_admin` (`ReviewController`) builds its
docheader itself and offers no hook of its own. TYPO3 13.4 provides two
generic events that reach it:

- `BeforeModuleCreationEvent` lets a listener change the configuration of
  any module before it is created, including its `routes`.
- `ModifyButtonBarEvent` is dispatched by every docheader button bar. It
  carries the buttons and the `ButtonBar`, but not the request.

`OverviewController` and `Overview.html` already render the list and open
the resolve dialog through `resolve-dialog.js`. `ConflictingVersions::findFor()`
collects the blocked versions over all workspaces the user can access.

## Goals / Non-Goals

**Goals:**
- Reach the conflicts view from the workspaces module, without leaving the
  module context: menu selection, page tree and module access stay the
  core module's.
- Keep the existing list and dialog code; move it, don't rewrite it.

**Non-Goals:**
- Marking conflicts in the rows of the core workspaces grid.
- Filtering the list by the selected page or depth.
- Refreshing the count without a page reload after resolving.

## Decisions

### The conflicts view is a route of `workspaces_admin`

A `BeforeModuleCreationEvent` listener adds the route `conflicts` to the
configuration of `workspaces_admin`. `ModuleRegistry` registers it as
`workspaces_admin.conflicts` under the module path, with the module in its
route options, so `BackendModuleValidator` checks the core module's access
and the backend keeps the module selected.

```mermaid
flowchart LR
    E[BeforeModuleCreationEvent<br/>workspaces_admin] -->|adds routes.conflicts| M[workspaces_admin]
    M --> D[_default: ReviewController]
    M --> C[conflicts: OverviewController]
```

Alternatives considered:
- *Third-level module with parent `workspaces_admin`*: the module validator
  redirects a second-level module that has submodules to its first
  submodule, so the core module would no longer open. Rejected.
- *Redeclaring `workspaces_admin` in our `Modules.php`*: modules are merged
  with `array_merge`, so we would have to copy the whole core configuration
  and keep it in sync. Rejected.
- *Standalone backend route*: works, but loses the module menu selection,
  the page tree and the module access check. Rejected.

### The button is added by a `ModifyButtonBarEvent` listener

The listener acts only when `$GLOBALS['TYPO3_REQUEST']` targets the route
`workspaces_admin` itself (not `workspaces_admin.conflicts`) and the user is
in a workspace. It counts the versions the conflicts view would list and
adds the button only when the count is above zero. The link keeps the `id`
query parameter so the back button can return to the same page.

The global request is the only way to learn the module in this event; the
listener fails closed (no button) when it is missing.

```mermaid
sequenceDiagram
    participant R as ReviewController
    participant B as ButtonBar
    participant L as Button listener
    participant V as ConflictingVersions
    R->>B: getButtons()
    B->>L: ModifyButtonBarEvent
    L->>V: findFor(user)
    V-->>L: versions of current workspace
    L-->>B: + Conflicts button (count)
```

### Own button class for the badge

Core buttons escape their label and have no badge option;
`FullyRenderedButton` wraps its HTML in a second `.btn`. A small class
implementing `ButtonInterface` renders a `btn btn-sm btn-default` link with
icon, label and `<span class="badge">` holding the count. Alternative: an
icon overlay (`overlay-warning`) needs no class but cannot show a number.

### Back button in the conflicts view

`OverviewController` adds a core `LinkButton` with the
`actions-view-go-back` icon to its docheader, linking to `workspaces_admin`
with the `id` it received.

### `findFor()` covers the current workspace only

`ConflictingVersions::findFor()` restricts the query to `$user->workspace`
and returns nothing in live. Its only callers are the conflicts view and the
button, so no separate method is needed. The per-version read check
(`VersionReadAccess::maySee`) stays.

### Implementation notes

- The route listener is `AddConflictsRoute`, the button listener
  `AddConflictsButton`, the badge button `Backend\Button\BadgeLinkButton`
  (setters instead of a constructor, so the service container can build it
  like the other classes).
- The backend takes the templates of a module route from the route's
  `packageName`, which is the workspaces package. `OverviewController`
  creates its module template from a copy of the route with our package
  name.
- The button listener identifies the workspaces module by the request
  attributes `module` (identifier `workspaces_admin`) and `route` (option
  `_identifier` equal to `workspaces_admin`), which excludes the conflicts
  route.
- The view keeps an `<h1>`, now with the label `overview.title`
  ("Conflicts") from `locallang.xlf`, which the button uses too.
  `Configuration/Icons.php` held only the module icon and is removed.
- The manual check in the DDEV backend moved to the workflow follow-up:
  DDEV serves the main checkout, so it can only run after the merge.

## Risks / Trade-offs

- [The count runs a query per workspace-aware table on every load of the
  workspaces module] → limited to one workspace; acceptable for a module
  that is opened on demand.
- [`BeforeModuleCreationEvent` and the core route layout are core internals
  that may change with a TYPO3 major] → covered by a functional test that
  resolves the route `workspaces_admin.conflicts`.
- [Reading `$GLOBALS['TYPO3_REQUEST']` in a listener] → only to pick the
  module; missing request means no button.
- [The count shown is from page load; it is stale after resolving in
  another tab] → the next load of the module corrects it.
