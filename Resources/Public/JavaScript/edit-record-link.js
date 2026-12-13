/**
 * Link of the resolve dialog to the record form: opens the form in the
 * backend's content area with the view the dialog was opened from as its
 * return URL, and closes the dialog. Outside a modal the plain link works.
 */

import RegularEvent from '@typo3/core/event/regular-event.js';

new RegularEvent('click', (event, link) => {
  const modal = window.frameElement?.closest('typo3-backend-modal');
  const contentContainer = top.TYPO3?.Backend?.ContentContainer;
  if (!modal || !contentContainer) {
    return;
  }
  event.preventDefault();
  // getUrl() keeps the module's entry URL after navigation inside the content frame.
  const opener = contentContainer.get().location;
  const url = new URL(link.href, window.location.href);
  url.searchParams.set('returnUrl', opener.pathname + opener.search);
  // Tells openResolveDialog not to refresh the content area it is loading.
  modal.dataset.workspacesguardEditRecord = '';
  contentContainer.setUrl(url.toString());
  modal.hideModal();
}).delegateTo(document, 'a[data-workspacesguard-edit-record]');
