# Tasks

## 1. Text merge in the domain

- [x] 1.1 Implement the tokenizer (HTML tags, whitespace runs and other character runs as tokens); verify with unit tests that tags are single tokens and that joining the tokens gives the input back for plain text, one-line rich text and `\r\n` line breaks
- [x] 1.2 Implement the token diff (common prefix/suffix trim plus Myers shortest edit script, with an edit-distance limit); verify with unit tests for insert, delete, replace, identical input, empty input and a case that exceeds the limit
- [x] 1.3 Implement `MergeChunk`, `MergeResult` and `TextMerge::merge()` for the three-way case (`unchanged`, `workspace`, `live`, `same`, `conflict`) with a result text for non-conflict chunks; verify with unit tests using a data provider, one row per merge scenario of the spec (non-overlapping, overlapping, same change, HTML tags kept whole) plus adjacent edits and changes at the start and end of the text
- [x] 1.4 Add the two-way mode of `TextMerge::merge()` for a NULL original and the fallback to one conflict chunk over the limit; verify with unit tests for the unverifiable-version scenario of the spec and the limit case

## 2. Merge data for resolvable fields

- [x] 2.1 Add a nullable `merge` property to `ResolvableField` and fill it in `ConflictResolver::resolvableFields()` for TCA `input` and `text` fields whose workspace and live values are not NULL, passing the original only when it is known; verify with assertions in the existing `ConflictResolverTest` scenario that the `bodytext` merge takes both changes, the `header` merge has a conflict chunk and the non-text field `header_link` (type link) has none

## 3. Merge view in the dialog

- [x] 3.1 Render merge-view fields in `Resolve.html` as a three-column grid with one row per chunk, marked chunks per side, conflict chunk radios (workspace, live, both, edit) with an edit textarea, a hidden `manual[<field>]` and the field option "use merge result"; keep the table for other fields; add the labels to `locallang.xlf`; verify by extending the existing `ResolveControllerTest` scenario: a text field shows its chunks and the "use merge result" option, a select field still shows its three values, and a POST with `decisions[f]=manual` and a merged `manual[f]` saves the value and removes the conflict
- [x] 3.2 Add `merge-view.js` (load it from the dialog) that keeps "use merge result" disabled until every conflict chunk of the field is decided, shows the joined result in the middle column and writes it into `manual[<field>]` on submit; verify with playwright-cli on a version with a `bodytext` conflict: the option is disabled until the chunks are decided, and saving with "both" and with "edit" stores the expected text
- [x] 3.3 Open the dialog with `Modal.sizes.full` in `resolve-dialog.js`; verify with playwright-cli that the overview module, the context menu and the field wizard open the full-size dialog

## 4. Integration check

- [x] 4.1 Run the unit and functional suites and check the functional test count stays below the budget (`.Build/bin/phpunit -c Build/FunctionalTests.xml --list-tests | grep -c '^ - '`); verify both suites are green
- [x] 4.2 Check an unverifiable version and a large rich text field (several KB, edited on both sides) in the browser with playwright-cli; verify the dialog shows two-way conflict chunks for the unverifiable version and stays responsive for the large field

## Workflow follow-up

- Archive the change after review.
