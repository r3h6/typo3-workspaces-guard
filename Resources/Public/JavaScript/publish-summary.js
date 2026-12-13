import Workspaces from '@typo3/workspaces/workspaces.js';
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import Notification from '@typo3/backend/notification.js';
import ImmediateAction from '@typo3/backend/action-button/immediate-action.js';

/**
 * Shows the summary of the guard's publish outcomes in the workspaces module.
 *
 * Core offers no hook for its publish actions, so this wraps the internal
 * sendRemoteRequest() of @typo3/workspaces/workspaces.js. Every publish flow
 * ends with reloading the record list (method getWorkspaceInfos); the
 * summary is fetched after that. It is also fetched once on load, because
 * the first list load may run before this module patched the method.
 * Fetches run one after another, so outcomes are never shown twice.
 */
const GRID_METHOD = 'getWorkspaceInfos';
const SUMMARY_ROUTE = 'workspacesguard_publish_summary';

let queue = Promise.resolve();

function reloadsGrid(payload) {
  return [payload].flat().some((call) => call?.method === GRID_METHOD);
}

function pageId() {
  return new URL(window.location.href).searchParams.get('id') ?? '0';
}

async function showSummary() {
  const response = await new AjaxRequest(TYPO3.settings.ajaxUrls[SUMMARY_ROUTE])
    .withQueryArguments({ id: pageId() })
    .get();
  const summary = await response.resolve();
  if (!summary) {
    return;
  }
  if (summary.severity === 'error') {
    const actions = summary.conflictsUrl
      ? [{ label: summary.conflictsLabel, action: new ImmediateAction(() => { window.location.href = summary.conflictsUrl; }) }]
      : [];
    Notification.error(summary.title, summary.message, 0, actions);
  } else {
    Notification.warning(summary.title, summary.message);
  }
}

function queueSummary() {
  queue = queue.then(showSummary).catch((error) => console.error('Workspaces Guard: publish summary failed', error));
}

const sendRemoteRequest = Workspaces?.prototype?.sendRemoteRequest;
if (typeof sendRemoteRequest === 'function') {
  Workspaces.prototype.sendRemoteRequest = function (payload, ...args) {
    const request = sendRemoteRequest.call(this, payload, ...args);
    if (reloadsGrid(payload)) {
      request.then(queueSummary, () => {});
    }
    return request;
  };
  queueSummary();
}
