# Tasks

## 1. Field kind and known originals

- [x] 1.1 Add the `FieldKind` enum and set it on `ResolvableField` in `ConflictResolver::resolvableFields()` from the record-type sub-schema (replacing the `richText` flag); verify with one more assertion block in `ConflictResolverTest::resolvesConflictsFieldByField` that `bodytext` of a CType `text` is `RichText`, `header` is `SingleLineText`, `categories` is `List` and `image` is `Child`
- [x] 1.2 Give an untouched relation field of a verifiable version the workspace value as known original; verify in the same test method that a categories conflict caused only by live has `originalKnown` and `original` equal to the workspace uid list, and an unverifiable version keeps an unknown original

## 2. List merge

- [x] 2.1 Add a separator to `MergeResult` (text joins non-empty chunk results with it; `''` for text) and verify the existing `TextMergeTest` stays green
- [x] 2.2 Add `ListMerge` (one chunk per item, live order then workspace additions, every one-side item a conflict without original); verify with unit tests in `Tests/Unit/Domain/Service/ListMergeTest.php` (data provider) for: live added, both added different items, one side removed and the other added, same change on both sides, unknown original
- [x] 2.3 Use `ListMerge` in `ConflictResolver` for `List` fields; verify in `ConflictResolverTest::resolvesConflictsFieldByField` that a live-only category addition pre-fills the live list without conflict, and that resolving with the merge result saves it as the version's categories (one more assertion, no new method)

## 3. Readable preview with side marks

- [x] 3.1 Fold `RenderedMerge` into a new `FieldPreview` domain service, moving `RenderedMergeTest` to `FieldPreviewTest` unchanged first and keeping it green
- [x] 3.2 Mark changed tokens with `workspacesguard-ws`, `workspacesguard-live` or `workspacesguard-both` per chunk kind in the workspace, live and result columns; build escaped previews for plain text kinds; verify with unit tests in `FieldPreviewTest` that a `<` in plain text is escaped, the result of "An pear" vs "One apple" marks "One" live and "pear" workspace, and tags are never marked
- [x] 3.3 Build labelled previews for `List`, `Child` and `Value` fields (`getRecordTitle()` for related records, `getProcessedValue()` for plain values, `[uid]` for unreadable records; added items marked, removed items struck through); verify with an assertion block in `ResolveControllerTest::dialogShowsAndResolvesConflicts` (no new method) that the categories preview shows the category titles and no uids, and a select field shows its item label

## 4. Dialog

- [x] 4.1 Replace the value table and the `Rendered` section in `Resolve.html` with one `Field` section (header with switch where the kind has one, original line, workspace/result/live columns, merge view, decisions) for all kinds, including the read-only dialog; verify by extending `ResolveControllerTest::dialogShowsAndResolvesConflicts` that header, bodytext and categories each render the three columns, only `RichText`, `MultiLineText` and `List` have a switch, and saving decisions works as before
- [x] 4.2 Add the inline merge for `SingleLineText` (stacked workspace/result/live lines, numbered placeholders, one choice row per conflict chunk labelled with the chunk texts, unchanged input names); verify by an assertion in `ResolveControllerTest` that the header renders no source grid and the chunk inputs keep their names
- [x] 4.3 Extend `merge-view.js` so the result column follows the decision for every field (workspace, live, merge result with placeholders, escaped manual value, "not decided"), list chunks join with `,`, and decided conflict chunks get their side's mark class; add the side colours to `merge-view.css` and `merge-preview.css` with the TYPO3 state variables; verify in the browser with playwright-cli on "Page Content 1" (tt_content version 6): header reads "One pear a day keeps the doctor away" in one line with "One" and "pear" in different colours, categories show titles with the live addition marked and "Use merge result" enabled, the result column changes with Keep workspace / Take live, and the rich-text view works as before in light and dark theme
- [x] 4.4 Run the unit and functional suites and verify they pass with the functional test count unchanged
