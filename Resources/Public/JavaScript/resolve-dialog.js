import Modal from '@typo3/backend/modal.js';
import RegularEvent from '@typo3/core/event/regular-event.js';

/**
 * Opens the resolve dialog in an iframe modal and calls onClose once the
 * modal is closed after a decision was saved in it, or while one is being
 * saved, so the opener can show the new state. A modal left for the record
 * form skips onClose, as the content area is already loading the form.
 */
export function openResolveDialog(url, title, onClose = () => window.location.reload()) {
  const modal = Modal.advanced({
    type: Modal.types.iframe,
    content: url,
    size: Modal.sizes.full,
    title: title || '',
  });
  let resolved = false;
  // A decision is saved once the form is posted; closing before its response loads must still refresh.
  let saving = false;
  // The modal renders its iframe later; load does not bubble, so it is caught on the way down.
  modal.addEventListener('load', (event) => {
    if (event.target.localName !== 'iframe') {
      return;
    }
    const dialogDocument = event.target.contentDocument;
    saving = false;
    if (dialogDocument?.querySelector('[data-workspacesguard-resolved]')) {
      resolved = true;
    }
    dialogDocument?.addEventListener('submit', () => {
      saving = true;
    });
  }, true);
  modal.addEventListener('typo3-modal-hidden', () => {
    if ((resolved || saving) && modal.dataset.workspacesguardEditRecord === undefined) {
      onClose();
    }
  });
  return modal;
}

new RegularEvent('click', (event, target) => {
  event.preventDefault();
  openResolveDialog(target.href, target.dataset.workspacesguardResolve);
}).delegateTo(document, 'a[data-workspacesguard-resolve]');
