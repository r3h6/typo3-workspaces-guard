import { openResolveDialog } from '@r3h6/workspaces-guard/resolve-dialog.js';

export default class ContextMenuActions {
  static resolveConflicts(table, uid, dataset) {
    openResolveDialog(dataset.resolveUrl, '', () => top.TYPO3.Backend.ContentContainer.refresh());
  }
}
