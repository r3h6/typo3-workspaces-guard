# Tasks

## 1. Domain: rename the manual resolution (BREAKING)

- [x] 1.1 Rename `Resolution::Manual` to `Resolution::Merge` backed by `merge` and `FieldDecision::$manualValue` to `$mergedValue` (exception message included), update `ConflictResolver` and `ConflictResolverTest` (the "Manual value" case becomes a merged value on `header_link`); verify `ConflictResolverTest` passes
- [x] 1.2 Map every posted choice in `ResolveController::resolve()` with `Resolution::tryFrom()`, drop `MERGE_RESULT` and the `manual[...]` read; in `ResolveControllerTest` post `categories => merge` with `merge[categories]` and assert that a posted `decisions[x]=manual` with `manual[x]` changes nothing; verify `ResolveControllerTest` passes

## 2. Dialog: no whole-value editing, one record form link

- [x] 2.1 In `ResolveControllerTest`, replace the manual-edit assertions (categories, header, bodytext, header_layout) with: no field section contains `name="manual[` or `-manual"`, the dialog contains the record form link exactly once, and the read-only dialog contains none; verify the test fails
- [x] 2.2 Remove the manual radio and textarea from `Resolve.html`, render the record form link once next to the submit button when the user may resolve, and drop the per-field link of inline and file fields (keep their hint); verify `ResolveControllerTest` passes
- [x] 2.3 Remove `this.manual` and the `manual` branch of `showResult()` from `merge-view.js`; verify in the browser (`playwright-cli`) that the result column follows workspace, live and chunk decisions with no console errors
- [x] 2.4 Remove `dialog.choice.manual` from `locallang.xlf` and reword `dialog.stageHint` (no "editing manually") and `dialog.inlineHint` (points to the record form link); verify `grep -rn "choice.manual" Resources Classes` finds nothing

## 3. Integration

- [x] 3.1 Run the unit and functional suites and `openspec validate drop-manual-edit-from-resolve-dialog --strict`; verify all pass and the functional test count did not grow
