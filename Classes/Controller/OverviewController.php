<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use R3H6\WorkspacesGuard\Domain\Model\ConflictingVersion;
use R3H6\WorkspacesGuard\Domain\Repository\ConflictingVersions;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * Lists the versions that cannot be published until they are resolved.
 */
#[AsController]
final readonly class OverviewController
{
    public function __construct(
        private ConflictingVersions $conflictingVersions,
        private ModuleTemplateFactory $moduleTemplateFactory,
        private TcaSchemaFactory $tcaSchemaFactory,
        private UriBuilder $uriBuilder,
        private PageRenderer $pageRenderer,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $this->pageRenderer->loadJavaScriptModule('@r3h6/workspaces-guard/resolve-dialog.js');
        $view = $this->moduleTemplateFactory->create($request);
        $view->assign('versions', array_map($this->row(...), $this->conflictingVersions->findFor($this->getBackendUser())));
        return $view->renderResponse('Overview');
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
