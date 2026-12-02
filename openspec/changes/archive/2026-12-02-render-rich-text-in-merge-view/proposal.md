# Proposal

## Why

The merge view shows rich-text fields such as `tt_content.bodytext` as HTML
source. Editors work with these fields in the RTE and cannot easily judge a
merge from markup, so they need to see the formatted text.

## What Changes

- Rich-text fields (TCA `enableRichtext`) in the merge view get a switch
  between "Rendered" (default) and "Source". Plain `input` and `text` fields
  keep the source view and get no switch.
- Rendered mode shows the workspace value, the merge result and the live
  value as whole rendered HTML, side by side. Changed text is marked; tags
  are never marked, so the markup stays valid.
- The rendered result follows the conflict chunk decisions. Undecided
  conflict chunks show as a placeholder.
- Conflict chunks are decided in Source mode only. In Rendered mode, a hint
  names the number of undecided chunks and switches to Source.
- The workspace and live columns are sanitized on the server. All rendered
  columns, including the result the browser joins from the chunk decisions,
  are shown in sandboxed frames that allow no scripts, so field content
  cannot run code in the backend.
- Rendered mode does not load frontend CSS. Loading the content CSS of the
  field's RTE preset is out of scope (`rte_ckeditor` is no dependency).

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `conflict-resolution`: adds a rendered mode for rich-text fields in the
  merge view, the switch between rendered and source mode, and the rule
  that rendered field content is sanitized and cannot run scripts.

## Impact

- `Classes/Domain/`: a service that builds the marked HTML of one side and
  of the pre-filled result from the merge chunks, and sanitizes it.
- `ConflictResolver` / `ResolvableField`: whether a field is rich text.
- `Resources/Private/Templates/Resolve.html`, `Resources/Public/JavaScript/merge-view.js`
  and the dialog CSS: switch, sandboxed preview frames, live result render.
- Depends on `add-merge-view-to-resolve-dialog`, which is archived on branch
  `task/add-merge-view-to-resolve-dialog` and not yet on `main`.
- Uses `typo3/html-sanitizer` through TYPO3 core; no new dependency.
