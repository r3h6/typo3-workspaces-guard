<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\EventListener;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Module\ModuleInterface;
use TYPO3\CMS\Backend\Template\Components\ModifyButtonBarEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Page\PageRenderer;

/**
 * Loads the publish summary into the record list of the workspaces module in
 * a workspace. The module renders no event of its own, so the docheader
 * buttons event is used, which every module render fires; the module is
 * taken from the global request as in AddConflictsButton.
 */
#[AsEventListener]
final readonly class LoadPublishSummary
{
    public function __construct(private PageRenderer $pageRenderer) {}

    public function __invoke(ModifyButtonBarEvent $event): void
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        if (!$request instanceof ServerRequestInterface || !$this->isWorkspacesModule($request) || $this->getBackendUser()->workspace <= 0) {
            return;
        }
        $this->pageRenderer->loadJavaScriptModule('@r3h6/workspaces-guard/publish-summary.js');
    }

    private function isWorkspacesModule(ServerRequestInterface $request): bool
    {
        $module = $request->getAttribute('module');
        return $module instanceof ModuleInterface
            && $module->getIdentifier() === AddConflictsRoute::module()
            && $request->getAttribute('route')?->getOption('_identifier') === AddConflictsRoute::module();
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}
