<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\EventListener;

use Psr\Http\Message\ServerRequestInterface;
use R3H6\WorkspacesGuard\Backend\Button\BadgeLinkButton;
use R3H6\WorkspacesGuard\Domain\Repository\ConflictingVersions;
use TYPO3\CMS\Backend\Module\ModuleInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\ModifyButtonBarEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * Adds the conflicts button with the count of blocked versions, also 0, to
 * the docheader of the workspaces module in every workspace, not in live and
 * not without any workspace access (-99). The event carries no request, so the
 * module is taken from the global request; without one there is no button.
 */
#[AsEventListener]
final readonly class AddConflictsButton
{
    public function __construct(
        private ConflictingVersions $conflictingVersions,
        private UriBuilder $uriBuilder,
        private IconFactory $iconFactory,
    ) {}

    public function __invoke(ModifyButtonBarEvent $event): void
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        if (!$request instanceof ServerRequestInterface || !$this->isWorkspacesModule($request)) {
            return;
        }
        $backendUser = $this->getBackendUser();
        if ($backendUser->workspace <= 0) {
            return;
        }
        $count = count($this->conflictingVersions->findFor($backendUser));
        $button = (new BadgeLinkButton())
            ->setHref((string)$this->uriBuilder->buildUriFromRoute(AddConflictsRoute::route(), ['id' => (int)($request->getQueryParams()['id'] ?? 0)]))
            ->setIcon($this->iconFactory->getIcon('actions-code-merge', IconSize::SMALL))
            ->setLabel($this->getLanguageService()->sL('LLL:EXT:workspaces_guard/Resources/Private/Language/locallang.xlf:overview.title'))
            ->setCount($count);
        $buttons = $event->getButtons();
        $buttons[ButtonBar::BUTTON_POSITION_LEFT][] = [$button];
        $event->setButtons($buttons);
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

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
