<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use R3H6\WorkspacesGuard\Domain\Model\FieldDecision;
use R3H6\WorkspacesGuard\Domain\Model\FieldKind;
use R3H6\WorkspacesGuard\Domain\Model\ResolvableField;
use R3H6\WorkspacesGuard\Domain\Model\Resolution;
use R3H6\WorkspacesGuard\Domain\Service\AccessDeniedException;
use R3H6\WorkspacesGuard\Domain\Service\ConflictResolver;
use R3H6\WorkspacesGuard\Domain\Service\FieldPreview;
use R3H6\WorkspacesGuard\Domain\Service\VersionReadAccess;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * The resolve dialog: shows the fields to decide of one version and saves
 * the decisions. Opened in an iframe modal.
 */
#[AsController]
final readonly class ResolveController
{
    private const LABELS = 'LLL:EXT:workspaces_guard/Resources/Private/Language/locallang.xlf:';

    /**
     * The choice that saves the merge result, posted apart from the manual
     * value so a field can offer both.
     */
    private const MERGE_RESULT = 'merge';

    public function __construct(
        private ConflictResolver $conflictResolver,
        private VersionReadAccess $versionReadAccess,
        private ModuleTemplateFactory $moduleTemplateFactory,
        private TcaSchemaFactory $tcaSchemaFactory,
        private UriBuilder $uriBuilder,
        private FieldPreview $fieldPreview,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $view = $this->moduleTemplateFactory->create($request);
        // The modal has its own title and close button.
        $view->getDocHeaderComponent()->disable();
        $table = (string)($request->getQueryParams()['table'] ?? '');
        $versionUid = $this->versionUid($table, (int)($request->getQueryParams()['uid'] ?? 0));
        if ($versionUid === null || !$this->mayRead($table, $versionUid)) {
            $view->addFlashMessage($this->translate('dialog.noVersion'), '', ContextualFeedbackSeverity::INFO);
            return $view->renderResponse('Resolve');
        }

        if ($request->getMethod() === 'POST') {
            $this->resolve($table, $versionUid, (array)($request->getParsedBody() ?? []), $view);
        }

        $onlyField = (string)($request->getQueryParams()['field'] ?? '');
        $fields = array_values(array_filter(
            $this->conflictResolver->resolvableFields($table, $versionUid),
            static fn(ResolvableField $field): bool => $onlyField === '' || $field->field === $onlyField
        ));
        $accessProblem = $this->conflictResolver->accessProblem($table, $versionUid, $this->getBackendUser());
        $version = BackendUtility::getRecord($table, $versionUid, '*', '', false) ?? [];
        $view->assignMultiple([
            'table' => $table,
            'versionUid' => $versionUid,
            'recordTitle' => BackendUtility::getRecordTitle($table, $version),
            'fields' => $fields,
            'rows' => $this->rows($table, $fields),
            'hasMerge' => array_filter($fields, static fn(ResolvableField $field): bool => $field->merge !== null) !== [],
            'accessProblem' => $accessProblem?->value,
            'workspaceTitle' => (string)(BackendUtility::getRecord('sys_workspace', (int)($version['t3ver_wsid'] ?? 0), 'title')['title'] ?? ''),
            'editUrl' => (string)$this->uriBuilder->buildUriFromRoute('record_edit', ['edit' => [$table => [(int)($version['t3ver_oid'] ?? 0) => 'edit']]]),
        ]);
        return $view->renderResponse('Resolve');
    }

    /**
     * @param array<string, mixed> $body
     */
    private function resolve(string $table, int $versionUid, array $body, ModuleTemplate $view): void
    {
        $decisions = [];
        foreach ((array)($body['decisions'] ?? []) as $field => $choice) {
            $resolution = $choice === self::MERGE_RESULT ? Resolution::Manual : Resolution::tryFrom((string)$choice);
            if ($resolution !== null) {
                $manualValue = match (true) {
                    $choice === self::MERGE_RESULT => (string)($body['merge'][$field] ?? ''),
                    $resolution === Resolution::Manual => (string)($body['manual'][$field] ?? ''),
                    default => null,
                };
                $liveFingerprint = (string)($body['liveFingerprint'][$field] ?? '');
                $decisions[] = new FieldDecision((string)$field, $resolution, $manualValue, $liveFingerprint);
            }
        }
        if ($decisions === []) {
            return;
        }
        try {
            $this->conflictResolver->resolve($table, $versionUid, $decisions, $this->getBackendUser());
            $view->addFlashMessage($this->translate('dialog.resolved'), '', ContextualFeedbackSeverity::OK);
        } catch (AccessDeniedException | \InvalidArgumentException | \RuntimeException $exception) {
            $view->addFlashMessage($exception->getMessage(), $this->translate('dialog.notResolved'), ContextualFeedbackSeverity::ERROR);
        }
    }

    /**
     * The version for a version uid, or the version in the current workspace
     * for a live uid.
     */
    private function versionUid(string $table, int $uid): ?int
    {
        if (!$this->tcaSchemaFactory->has($table) || !$this->tcaSchemaFactory->get($table)->isWorkspaceAware()) {
            return null;
        }
        $record = BackendUtility::getRecord($table, $uid, 'uid,t3ver_oid', '', false);
        if ($record === null) {
            return null;
        }
        if ((int)$record['t3ver_oid'] > 0) {
            return (int)$record['uid'];
        }
        $version = BackendUtility::getWorkspaceVersionOfRecord((int)$this->getBackendUser()->workspace, $table, $uid, 'uid');
        return $version === false ? null : (int)$version['uid'];
    }

    private function mayRead(string $table, int $versionUid): bool
    {
        $version = BackendUtility::getRecord($table, $versionUid, 'pid,t3ver_oid,t3ver_wsid', '', false);
        return $version !== null && $this->versionReadAccess->maySeeVersion($this->getBackendUser(), $table, $version);
    }

    /**
     * Every field comes with its preview; a merged field of a kind with a
     * merge view gets the switch to it, a merged single-line text field is
     * decided in its result line.
     *
     * @param list<ResolvableField> $fields
     * @return list<array{name: string, label: string, kind: string, field: ResolvableField, preview: array<string, mixed>, mergeView: bool, inlineMerge: bool}>
     */
    private function rows(string $table, array $fields): array
    {
        return array_map(fn(ResolvableField $field): array => [
            'name' => $field->field,
            'label' => $this->fieldLabel($table, $field->field),
            'kind' => $field->kind->value,
            'field' => $field,
            'preview' => $this->fieldPreview->preview($table, $field),
            'mergeView' => $field->merge !== null && $field->kind->hasMergeView(),
            'inlineMerge' => $field->merge !== null && $field->kind === FieldKind::SingleLineText,
        ], $fields);
    }

    private function fieldLabel(string $table, string $field): string
    {
        $label = $this->getLanguageService()->sL($this->tcaSchemaFactory->get($table)->getField($field)->getLabel());
        return $label !== '' ? $label : $field;
    }

    private function translate(string $key): string
    {
        return $this->getLanguageService()->sL(self::LABELS . $key);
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
