<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Hook;

use R3H6\WorkspacesGuard\Domain\Service\VersionStateService;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Keeps the conflict state current when records are saved: a save in a
 * workspace records the fields it changed in the version, a save in live
 * recomputes the versions of the record.
 */
#[Autoconfigure(public: true, shared: false)]
final class DataHandlerHook
{
    /**
     * @var array<string, array<int, array{values: array<string, string|null>, writtenFields: list<string>, versionExisted: bool, workspace: int}>>
     */
    private array $workspaceSnapshots = [];

    /**
     * @var array<string, array<int, true>>
     */
    private array $savedLiveRecords = [];

    public function __construct(
        private readonly VersionStateService $versionStateService,
        private readonly TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    /**
     * @param array<string, mixed> $incomingFieldArray
     */
    public function processDatamap_preProcessFieldArray(array &$incomingFieldArray, string $table, int|string $id, DataHandler $dataHandler): void
    {
        if (!MathUtility::canBeInterpretedAsInteger($id) || !$this->isWorkspaceAware($table)) {
            return;
        }
        $record = BackendUtility::getRecord($table, (int)$id, 'uid,t3ver_oid,t3ver_wsid', '', false);
        if ($record === null) {
            return;
        }
        $workspace = $dataHandler->BE_USER->workspace;
        if ($workspace === 0) {
            if ((int)$record['t3ver_wsid'] === 0) {
                $this->savedLiveRecords[$table][(int)$record['uid']] = true;
            }
            return;
        }
        $liveUid = (int)$record['t3ver_oid'] ?: (int)$record['uid'];
        $version = BackendUtility::getWorkspaceVersionOfRecord($workspace, $table, $liveUid, 'uid');
        $this->workspaceSnapshots[$table][$liveUid] ??= [
            'values' => $this->versionStateService->snapshot($table, $version ? (int)$version['uid'] : $liveUid),
            'writtenFields' => [],
            'versionExisted' => $version !== false,
            'workspace' => $workspace,
        ];
        $snapshot = &$this->workspaceSnapshots[$table][$liveUid];
        $snapshot['writtenFields'] = array_values(array_unique([...$snapshot['writtenFields'], ...array_keys($incomingFieldArray)]));
    }

    public function processDatamap_afterAllOperations(DataHandler $dataHandler): void
    {
        foreach ($this->workspaceSnapshots as $table => $snapshots) {
            foreach ($snapshots as $liveUid => $snapshot) {
                $version = BackendUtility::getWorkspaceVersionOfRecord($snapshot['workspace'], $table, $liveUid, 'uid');
                if ($version !== false) {
                    $this->versionStateService->recordChanges($table, (int)$version['uid'], $snapshot['values'], $snapshot['writtenFields'], !$snapshot['versionExisted']);
                }
            }
        }
        foreach ($this->savedLiveRecords as $table => $uids) {
            foreach (array_keys($uids) as $uid) {
                $this->versionStateService->recomputeVersionsOf($table, $uid);
            }
        }
        $this->workspaceSnapshots = [];
        $this->savedLiveRecords = [];
    }

    private function isWorkspaceAware(string $table): bool
    {
        return $this->tcaSchemaFactory->has($table) && $this->tcaSchemaFactory->get($table)->isWorkspaceAware();
    }
}
