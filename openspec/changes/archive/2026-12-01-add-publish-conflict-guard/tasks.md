# Tasks

## 1. Extension and test setup

- [x] 1.1 Scaffold the extension `r3h6/workspaces-guard` for TYPO3 13.4 (composer.json requiring `typo3/cms-core` and `typo3/cms-workspaces` ^13.4, `Configuration/Services.yaml`, `ext_localconf.php`, icon) with `.Build` as vendor and web dir; verify `composer install` succeeds and `typo3 extension:list` shows the extension active
- [x] 1.2 Set up a TYPO3 13.4 instance in DDEV with workspaces and scheduler (`typo3 setup`); verify the backend login works and a workspace can be created
- [x] 1.3 Add `typo3/testing-framework` with `Build/UnitTests.xml` and `Build/FunctionalTests.xml`, plus a shared functional fixture (pages, tt_content with inline file references and categories, two workspaces, an editor with workspace access); verify both suites run green with one smoke test each

## 2. Spikes on design risks

- [x] 2.1 Spike: check whether inline, file and MM fields differ between a fresh version and its live record without any live change; record the outcome in design.md (D3/Risks) and adjust the relation-field rule if it does
- [x] 2.2 Spike: check which uid FormEngine exposes in a workspace (`uid` vs `_ORIG_uid`) and whether the overlaid row contains the non-TCA state column; record the outcome in design.md (D7)
- [x] 2.3 Spike: confirm the guard's `processCmdmap_beforeStart` runs after ext:workspaces' hook and sees the expanded cmdmap, and how the workspace module shows DataHandler errors and flash messages after an AJAX publish; record the outcome in design.md (D5)

## 3. State column and domain model

- [x] 3.1 Add the `tx_workspacesguard_state` JSON column to every table with `ctrl.versioningWS` through an `AlterTableDefinitionStatementsEvent` listener; verify with a functional test that pages and tt_content have the column and a non-versioned table does not
- [x] 3.2 Implement the `VersionState` value object with JSON round-trip (changed fields with originals, conflicts, unverifiable, checked); verify with unit tests including `changed: null`
- [x] 3.3 Implement `ComparableFields` (excluded system and bookkeeping fields, fields core keeps from live, relation-field marking); verify with a functional test against the core TCA of pages and tt_content
- [x] 3.4 Implement `ConflictDetector` covering every rule of the conflict-detection spec (changed and conflicting fields, same change on both sides, field set back to original, untouched relation field differing from live, no history and no difference, unverifiable); verify with unit tests using data providers, one row per spec scenario
- [x] 3.5 Implement `VersionHistory` (earliest original value per field of one version from `sys_history`) and `VersionStateRepository` (raw read and write of the column); verify with a functional test on fixture history rows
- [x] 3.6 Implement `RecordValues`: comparable values of a live record or version with relation fields resolved to lists of related live uids in relation order; verify with a functional test on the fixture (MM categories, file references, a version with a replaced category)

## 4. Keeping the state current

- [x] 4.1 Register a DataHandler hook that records newly changed fields and recomputes the state when a version is saved in its workspace, and recomputes all versions of a record when it is saved in live; detect relation changes by comparing the resolved lists before and after the write; verify with a functional scenario test covering "first change", "later changes keep the original", "set back to original", "category replaced in the workspace" and "live record saved"
- [x] 4.2 Add an `AfterRecordPublishedEvent` listener that recomputes the other workspaces' versions of the published record and clears the state of the live row; verify by extending the scenario test with "other workspace published" and "live record has no conflict state"
- [x] 4.3 Verify, in the same scenario test, that the recorded originals survive deleting the version's `sys_history` rows

## 5. Recompute command

- [x] 5.1 Implement `workspacesguard:recompute [--workspace=<id>]`: build `changed` from history for versions without state, mark versions without history that differ from live, and versions whose relation lists differ from live, as unverifiable, recompute all versions and print conflicting and unverifiable counts; verify with a functional test covering the spec scenarios, including a live change made by SQL
- [x] 5.2 Write the README: installation (schema update, initial recompute run, scheduler task), what the extension detects, and the limitation that workspace edits outside DataHandler are not tracked; verify the documented commands run as written in DDEV

## 6. Publish guard

- [x] 6.1 Implement the guard in `processCmdmap_beforeStart`: recompute each published version from the current rows and copy live values of untouched non-relation fields into the version with a raw update; verify with a functional scenario test covering "live edit of an untouched field survives" and "workspace allows publishing only from the publish stage"
- [x] 6.2 Block conflicting and unverifiable versions by removing their publish commands from the cmdmap; verify by extending the scenario test with "conflict blocks publish", "unverifiable version" and "live changed without DataHandler just before publish", asserting that both live and version rows are unchanged
- [x] 6.3 Block whole dependency groups (inline and file parent-child) while publishing unrelated records; verify by extending the scenario test with the "conflicting inline child" case
- [x] 6.4 Write a DataHandler log entry and enqueue a flash message naming record, workspace and conflicting fields (or "unverifiable") for each blocked record; verify in the scenario test via `sys_log` and the flash message queue, and add an auto-publish command case
- [x] 6.5 Document the publish behavior (what is kept from live, what blocks, where the message appears) in the README

## 7. Resolving conflicts

- [x] 7.1 Implement a domain service that resolves fields with "take live", "keep workspace" and "edit manually": write content changes through DataHandler in the version's workspace, then set the original of every resolved field to the current live value; verify with a functional scenario test covering the three choices, "live changes again after resolving" and both stage scenarios
- [x] 7.2 Support resolving unverifiable versions by listing every field that differs from live and building `changed` from the decisions; verify by extending the scenario test with "deciding all differing fields"
- [x] 7.3 Enforce access: resolving only in the version's workspace with edit permission on the record, read-only otherwise; verify in the scenario test with an editor in another workspace and an editor without edit access to the page
- [x] 7.4 Add the backend route and dialog (original, live and workspace value per field, optional single field, read-only hint) plus the JS module that opens it as an iframe modal and reloads the opener on close; verify with a functional request test of the route and a manual check in the backend

## 8. Entry points

- [x] 8.1 Add the overview module listing conflicting and unverifiable versions in the workspaces the user can access, with a link that opens the dialog; verify with a functional test of the listing query, including the workspace access scenario
- [x] 8.2 Add the context menu item provider shown only when the record's version in the current workspace is conflicting or unverifiable; verify with a functional test for a conflicting record and for a record without conflict
- [x] 8.3 Add the field wizard to every column of workspace-aware tables in an `AfterTcaCompilationEvent` listener, rendering only for conflicting fields and opening the dialog for that field; verify with a functional test of the compiled TCA and of the wizard output for a conflicting and a non-conflicting field
- [x] 8.4 Document resolving (overview module, context menu, field wizard, the three choices and their effect on the stage) in the README

## 9. Integration

- [x] 9.1 Run an end-to-end backend check in DDEV with the browser: create a conflict, see it in the overview module, the context menu and the field wizard, confirm the publish is blocked with a message, resolve it and publish successfully
- [x] 9.2 Run the unit and functional suites and verify they pass, with the functional test count below 250

## Workflow follow-up

- Archive the change after review and sync its specs into `openspec/specs/`.
