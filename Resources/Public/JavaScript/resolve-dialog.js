import Modal from '@typo3/backend/modal.js';
import RegularEvent from '@typo3/core/event/regular-event.js';

/**
 * Opens the resolve dialog in an iframe modal and calls onClose once the
 * modal is closed, so the opener can show the new state.
 */
export function openResolveDialog(url, title, onClose = () => window.location.reload()) {
  const modal = Modal.advanced({
    type: Modal.types.iframe,
    content: url,
    size: Modal.sizes.large,
    title: title || '',
  });
  modal.addEventListener('typo3-modal-hidden', onClose);
  return modal;
}

new RegularEvent('click', (event, target) => {
  event.preventDefault();
  openResolveDialog(target.href, target.dataset.workspacesguardResolve);
}).delegateTo(document, 'a[data-workspacesguard-resolve]');
