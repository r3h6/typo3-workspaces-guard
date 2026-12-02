# Tasks

## 1. Rich-text detection

- [x] 1.1 Add a `richText` flag to `ResolvableField` and set it in `ConflictResolver::resolvableFields()` from the version's record-type sub-schema (`TextFieldType::isRichText()`, main schema for tables without types); verify with one more assertion block in `ConflictResolverTest::resolvesConflictsFieldByField` that `bodytext` of a CType `text` and of a CType `textpic` version is rich text (core enables the RTE for both through `columnsOverrides`) and `header` is not

## 2. Marked and sanitized HTML

- [x] 2.1 Add the domain service `RenderedMerge` that builds the workspace and live HTML from a `MergeResult`, wrapping only the non-whitespace text tokens of changed chunks in `<mark>`; verify with unit tests in `Tests/Unit/Domain/Service/RenderedMergeTest.php` (data provider) that tags and attribute values are never wrapped, unchanged chunks are not marked, and joining the HTML with the marks removed gives the side's value back
- [x] 2.2 Add per-chunk marked HTML (result; workspace and live for conflict chunks) and the pre-filled result with a placeholder per conflict chunk; verify with unit tests in `RenderedMergeTest`
- [x] 2.3 Sanitize the workspace, live and pre-filled result HTML with the core `default` sanitizer preset; verify in a functional test assertion (sanitizer needs the TYPO3 container) that `onerror` and `<script>` are removed and `<mark>`, `<strong>` and `<p>` kept

## 3. Dialog

- [x] 3.1 Pass the rendered HTML for rich-text fields from `ResolveController` to the template and add the rendered block (three `<iframe sandbox srcdoc>` frames with a link to `Resources/Public/Css/merge-preview.css` (no `<base href>`: the backend CSP has `base-uri 'none'`)), the Rendered/Source switch and the undecided-chunk hint to `Resolve.html`; plain text fields get neither; verify by extending `ResolveControllerTest::dialogShowsAndResolvesConflicts` (no new method) for a CType `text` bodytext: frames with sanitized documents (task 2.3) and with an empty `sandbox` attribute and the switch are rendered, `onerror`/`<script>` are absent from the frame source, and `header` has no switch
- [x] 3.2 Extend `merge-view.js`: hide the source grid on load for rich-text fields, toggle the modes, rebuild the result frame's `srcdoc` from the marked chunk HTML on every decision change with placeholders for undecided chunks, update the undecided count, and switch to Source from the hint; add `merge-preview.css` (mark and placeholder styles, readable defaults) and frame styles to `merge-view.css`; verify in the browser with playwright-cli on a CType `text` record with one conflict chunk: rendered by default, decision in Source shows up rendered, no `alert` fires for a live value with `<img onerror>` and `<script>`, and no CSP violation blocks the preview stylesheet
- [x] 3.3 Run the unit and functional suites and verify they pass with the functional test count unchanged

## Workflow follow-up

- Ship on top of `task/add-merge-view-to-resolve-dialog` (merge it into `main` first, or branch from it).
- Add a `TODO.md` entry for loading the RTE preset's `contentsCss` into the preview when `rte_ckeditor` is installed.
