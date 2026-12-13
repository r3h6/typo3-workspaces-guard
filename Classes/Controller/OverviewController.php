<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use R3H6\WorkspacesGuard\Domain\Model\ConflictingVersion;
use R3H6\WorkspacesGuard\Domain\Repository\ConflictingVersions;
use R3H6\WorkspacesGuard\EventListener\AddConflictsRoute;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\Buttons\LinkButton;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Lists the versions of the current workspace that cannot be published until
 * they are resolved. Served as a route of the workspaces module.
 */
#[AsController]
final readonly class OverviewController
{
    private const PACKAGE = 'r3h6/workspaces-guard';
    private const LABELS = 'LLL:EXT:workspaces_guard/Resources/Private/Language/locallang.xlf:';

    public function __construct(
        private ConflictingVersions $conflictingVersions,
        private ModuleTemplateFactory $moduleTemplateFactory,
        private TcaSchemaFactory $tcaSchemaFactory,
        private UriBuilder $uriBuilder,
        private PageRenderer $pageRenderer,
        private IconFactory $iconFactory,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $this->pageRenderer->loadJavaScriptModule('@r3h6/workspaces-guard/resolve-dialog.js');
        $view = $this->moduleTemplateFactory->create($this->withOwnTemplates($request));
        $view->setTitle($this->getLanguageService()->sL(self::LABELS . 'overview.title'));
        $this->addBackButton($view, (int)($request->getQueryParams()['id'] ?? 0));
        $view->assign('versions', array_map($this->row(...), $this->conflictingVersions->findFor($this->getBackendUser())));
        return $view->renderResponse('Overview');
    }

    /**
     * The route belongs to the workspaces module, whose package the backend
     * would take the templates from.
     */
    private function withOwnTemplates(ServerRequestInterface $request): ServerRequestInterface
    {
        $route = clone $request->getAttribute('route');
        $route->setOption('packageName', self::PACKAGE);
        return $request->withAttribute('route', $route);
    }

    private function addBackButton(ModuleTemplate $view, int $pageId): void
    {
        $buttonBar = $view->getDocHeaderComponent()->getButtonBar();
        $backButton = GeneralUtility::makeInstance(LinkButton::class)
            ->setHref((string)$this->uriBuilder->buildUriFromRoute(AddConflictsRoute::module(), ['id' => $pageId]))
            ->setTitle($this->getLanguageService()->sL(self::LABELS . 'overview.back'))
            ->setShowLabelText(true)
            ->setIcon($this->iconFactory->getIcon('actions-view-go-back', IconSize::SMALL));
        $buttonBar->addButton($backButton, ButtonBar::BUTTON_POSITION_LEFT);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(ConflictingVersion $version): array
    {
        $schema = $this->tcaSchemaFactory->get($version->table);
        $languageService = $this->getLanguageService();
        $record = BackendUtility::getRecord($version->table, $version->versionUid, '*', '', false) ?? [];
        return [
            'version' => $version,
            'recordTitle' => BackendUtility::getRecordTitle($version->table, $record),
            'tableTitle' => $languageService->sL($schema->getTitle()),
            'workspaceTitle' => (string)(BackendUtility::getRecord('sys_workspace', $version->workspaceId, 'title')['title'] ?? $version->workspaceId),
            'fieldLabels' => implode(', ', array_map(
                static fn(string $field): string => $schema->hasField($field) ? ($languageService->sL($schema->getField($field)->getLabel()) ?: $field) : $field,
                $version->state->conflicts
            )),
            'resolveUrl' => (string)$this->uriBuilder->buildUriFromRoute('workspacesguard_resolve', ['table' => $version->table, 'uid' => $version->versionUid]),
        ];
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
