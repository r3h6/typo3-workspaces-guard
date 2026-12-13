<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\ContextMenu;

use R3H6\WorkspacesGuard\Domain\Model\ConflictingVersion;
use R3H6\WorkspacesGuard\Domain\Repository\ConflictingVersions;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\ContextMenu\ItemProviders\AbstractProvider;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * Offers to resolve conflicts when the record's version in the current
 * workspace is conflicting or unverifiable.
 */
#[Autoconfigure(public: true, shared: false)]
final class ResolveConflictsItemProvider extends AbstractProvider
{
    /**
     * @var array<mixed>
     */
    protected $itemsConfiguration = [
        'workspacesguardResolve' => [
            'type' => 'item',
            'label' => 'LLL:EXT:workspaces_guard/Resources/Private/Language/locallang.xlf:contextMenu.resolve',
            'iconIdentifier' => 'actions-code-merge',
            'callbackAction' => 'resolveConflicts',
        ],
    ];

    private ?ConflictingVersion $version = null;

    public function __construct(
        private readonly ConflictingVersions $conflictingVersions,
        private readonly TcaSchemaFactory $tcaSchemaFactory,
        private readonly UriBuilder $uriBuilder,
    ) {
        parent::__construct();
    }

    public function getPriority(): int
    {
        return 45;
    }

    public function canHandle(): bool
    {
        $workspace = $this->backendUser->workspace;
        if ($workspace === 0 || !$this->tcaSchemaFactory->has($this->table) || !$this->tcaSchemaFactory->get($this->table)->isWorkspaceAware()) {
            return false;
        }
        $record = BackendUtility::getRecord($this->table, (int)$this->identifier, 'uid,t3ver_oid', '', false);
        if ($record === null) {
            return false;
        }
        $liveUid = (int)$record['t3ver_oid'] ?: (int)$record['uid'];
        $this->version = $this->conflictingVersions->findOne($this->table, $liveUid, $workspace);
        return $this->version !== null;
    }

    /**
     * @param array<mixed> $items
     * @return array<mixed>
     */
    public function addItems(array $items): array
    {
        $this->initDisabledItems();
        return $items + $this->prepareItems($this->itemsConfiguration);
    }

    protected function canRender(string $itemName, string $type): bool
    {
        return $this->version !== null && !in_array($itemName, $this->disabledItems, true);
    }

    /**
     * @return array<string, string>
     */
    protected function getAdditionalAttributes(string $itemName): array
    {
        return [
            'data-callback-module' => '@r3h6/workspaces-guard/context-menu-actions',
            'data-resolve-url' => (string)$this->uriBuilder->buildUriFromRoute('workspacesguard_resolve', [
                'table' => $this->version->table,
                'uid' => $this->version->versionUid,
            ]),
        ];
    }
}
