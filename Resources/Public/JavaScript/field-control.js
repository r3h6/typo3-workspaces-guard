/**
 * Field control of the record form. A form with unsaved changes is saved
 * before the resolve dialog opens, as the form is reloaded after a saved
 * decision; the dialog for the field then opens once the saved form is
 * shown again, if the field is still in conflict.
 */

import DocumentService from '@typo3/core/document-service.js';
import FormEngine from '@typo3/backend/form-engine.js';
import Modal from '@typo3/backend/modal.js';
import RegularEvent from '@typo3/core/event/regular-event.js';
import Severity from '@typo3/backend/severity.js';
import { openResolveDialog } from '@r3h6/workspaces-guard/resolve-dialog.js';

const CONTROL = 'a[data-workspacesguard-field-control]';
const STORAGE_KEY = 'workspacesguard-resolve-after-save';
// A save that failed validation never reloads the form; its entry expires.
const MAX_AGE_MS = 60000;

function open(control) {
  openResolveDialog(control.href, control.dataset.workspacesguardFieldControl);
}

function saveAndOpen(control) {
  sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ url: control.href, time: Date.now() }));
  FormEngine.saveDocument();
}

/**
 * Takes the entry stored before the save; the dialog URL if it is recent.
 */
function takeUrlToOpen() {
  const entry = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? 'null');
  sessionStorage.removeItem(STORAGE_KEY);
  return entry !== null && Date.now() - entry.time < MAX_AGE_MS ? entry.url : null;
}

new RegularEvent('click', (event, control) => {
  event.preventDefault();
  if (!FormEngine.hasChange()) {
    open(control);
    return;
  }
  Modal.confirm(control.dataset.saveFirstTitle, control.dataset.saveFirstMessage, Severity.warning, [
    {
      text: control.dataset.saveFirstCancel,
      btnClass: 'btn-default',
      name: 'cancel',
      trigger: (clickEvent, modal) => modal.hideModal(),
    },
    {
      text: control.dataset.saveFirstSave,
      btnClass: 'btn-warning',
      name: 'save',
      trigger: (clickEvent, modal) => {
        modal.hideModal();
        saveAndOpen(control);
      },
    },
  ]);
}).delegateTo(document, CONTROL);

DocumentService.ready().then(() => {
  const url = takeUrlToOpen();
  const control = [...document.querySelectorAll(CONTROL)].find((candidate) => candidate.href === url);
  if (control) {
    open(control);
  }
});
