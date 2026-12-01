<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Form;

use R3H6\WorkspacesGuard\Domain\Model\VersionState;
use R3H6\WorkspacesGuard\Domain\Repository\VersionStateRepository;
use TYPO3\CMS\Backend\Form\AbstractNode;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;

/**
 * Shows a control next to a field of a version that is in conflict with
 * live; it opens the resolve dialog for this field. FormEngine edits the
 * version row itself, which holds the conflict state.
 */
final class ConflictFieldWizard extends AbstractNode
{
    public function __construct(
        private readonly UriBuilder $uriBuilder,
        private readonly IconFactory $iconFactory,
    ) {}

    public function render(): array
    {
        $result = $this->initializeResultArray();
        $row = $this->data['databaseRow'];
        $field = $this->data['fieldName'];
        $state = $this->state($row[VersionStateRepository::COLUMN] ?? null);
        if ($state === null || !in_array($field, $state->conflicts, true)) {
            return $result;
        }
        $label = $this->languageService()->sL('LLL:EXT:workspaces_guard/Resources/Private/Language/locallang.xlf:fieldWizard.resolve');
        $url = (string)$this->uriBuilder->buildUriFromRoute('workspacesguard_resolve', [
            'table' => $this->data['tableName'],
            'uid' => (int)$row['uid'],
            'field' => $field,
        ]);
        $result['html'] = sprintf(
            '<a class="btn btn-warning btn-sm" href="%s" data-workspacesguard-resolve="%s">%s %s</a>',
            htmlspecialchars($url),
            htmlspecialchars($label),
            $this->iconFactory->getIcon('actions-exclamation-triangle', IconSize::SMALL)->render(),
            htmlspecialchars($label)
        );
        $result['javaScriptModules'][] = JavaScriptModuleInstruction::create('@r3h6/workspaces-guard/resolve-dialog.js');
        return $result;
    }

    private function languageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }

    /**
     * FormEngine may hand over the JSON column decoded or as string.
     */
    private function state(mixed $value): ?VersionState
    {
        if (is_string($value)) {
            $value = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        }
        return is_array($value) ? VersionState::fromArray($value) : null;
    }
}
