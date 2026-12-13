# Tasks

## 1. No record form link from the record form

- [ ] 1.1 Extend the existing scenario in `ResolveControllerTest` with an assertion that the dialog with `field=header` does not contain `/record/edit`, and verify it fails
- [ ] 1.2 Leave out `editUrl` in `ResolveController` when the `field` query parameter is set, render the link in `Resolve.html` only when `editUrl` is set, and verify `ResolveControllerTest` passes

## 2. Refresh the opener only after a saved decision

- [ ] 2.1 Extend the existing `ResolveControllerTest` scenarios: a successful POST renders `data-workspacesguard-resolved`, while a GET and a POST rejected because live changed do not. Verify the new assertions fail
- [ ] 2.2 Assign `resolved` in `ResolveController::resolve()` on success, render the marker in `Resolve.html`, and verify `ResolveControllerTest` passes
- [ ] 2.3 In `openResolveDialog`, set a sticky flag when the modal iframe's document contains the marker after a load, and run `onClose` only when the flag is set. Check where the iframe lives in the TYPO3 13.4 modal first. Verify with playwright-cli: closing the dialog without saving does not reload the conflicts view, and closing it after a saved decision does

## 3. Save the record form before resolving from it

- [ ] 3.1 Give the field control its own marker attribute and load `field-control.js` from `ConflictFieldWizard` instead of `resolve-dialog.js`. Update the assertion in `ConflictFieldWizardTest` to the new attribute and verify it passes
- [ ] 3.2 Add `field-control.js`: when `FormEngine.hasChange()` is true, it confirms with "Save and resolve" / "Cancel". On confirm, it stores the dialog URL with a timestamp in sessionStorage and calls `FormEngine.saveDocument()`. Without changes, it opens the dialog directly. Add the labels to `locallang.xlf`. Verify with playwright-cli that cancelling keeps the unsaved value and opens no dialog
- [ ] 3.3 When `field-control.js` loads, it removes the stored entry. It opens the dialog only if the entry is under a minute old and a control with that URL is rendered. Verify with playwright-cli that changing another field, then using the control and confirming, saves the form, opens the dialog for the field, and still shows the saved value of the other field after a decision is saved and the dialog is closed
- [ ] 3.4 Verify with playwright-cli that opening the field dialog on a form without changes and closing it without a decision does not reload the form

## 4. Open the record form link in the content area

- [ ] 4.1 Replace `target="_top"` on the record form link in `Resolve.html` with a `data-workspacesguard-edit-record` marker. Extend the existing `ResolveControllerTest` scenario: the link still points once to `/record/edit` and has no `target="_top"`. Verify it passes
- [ ] 4.2 Handle the link click in the dialog page's module: append `returnUrl` from `top.TYPO3.Backend.ContentContainer.getUrl()`, load the URL with `ContentContainer.setUrl()`, flag the modal and hide it. `openResolveDialog` skips `onClose` for a flagged modal. Check that `getUrl()` returns the opener's current URL in TYPO3 13.4 first. Verify with playwright-cli: from the conflicts view, following the link opens the form inside the backend with the module menu still shown, and closing the form shows the conflicts view again

## 5. Integration

- [ ] 5.1 Run the unit and functional suites and verify both pass. Verify with playwright-cli that the context menu entry still refreshes the content frame after a saved decision and not after closing without one
