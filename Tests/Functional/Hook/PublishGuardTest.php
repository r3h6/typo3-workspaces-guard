<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional\Hook;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use R3H6\WorkspacesGuard\Domain\Repository\ConflictingVersions;
use R3H6\WorkspacesGuard\Domain\Repository\VersionStateRepository;
use R3H6\WorkspacesGuard\Messaging\PublishOutcomeNotifier;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Messaging\FlashMessageQueue;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\SysLog\Action\Database as DatabaseAction;
use TYPO3\CMS\Core\SysLog\Error as SystemLogErrorClassification;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Workspaces\Command\AutoPublishCommand;
use TYPO3\CMS\Workspaces\Service\StagesService;
use TYPO3\CMS\Workspaces\Service\WorkspaceService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PublishGuardTest extends FunctionalTestCase
{
    /**
     * Number of records core publishes per call when publishing a whole workspace.
     */
    private const MASS_PUBLISH_BATCH_SIZE = 30;

    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['r3h6/workspaces-guard'];

    private BackendUserAuthentication $user;

    #[Test]
    public function publishKeepsLiveChangesAndBlocksConflicts(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Scenario.csv');
        $this->user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->user);

        // Live edit of an untouched field survives
        $this->user->setWorkspace(1);
        $this->process(['tt_content' => [10 => ['header' => 'WS header']]]);
        $this->inLive(['tt_content' => [10 => ['bodytext' => 'New live text']]]);
        $this->publish(1, 'tt_content', 10);
        $live = $this->row('tt_content', 10);
        self::assertSame('WS header', $live['header'], 'untouched field: workspace change is published');
        self::assertSame('New live text', $live['bodytext'], 'untouched field: live edit survives the publish');

        // Workspace allows publishing only from the publish stage
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_workspace')
            ->update('sys_workspace', ['publish_access' => WorkspaceService::PUBLISH_ACCESS_ONLY_IN_PUBLISH_STAGE], ['uid' => 2]);
        $this->user->setWorkspace(2);
        $this->process(['tt_content' => [11 => ['header' => 'WS two header']]]);
        $this->inLive(['tt_content' => [11 => ['bodytext' => 'New live text 11']]]);
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->update('tt_content', ['t3ver_stage' => StagesService::STAGE_PUBLISH_ID], ['uid' => $this->versionUid(2, 'tt_content', 11)]);
        $this->publish(2, 'tt_content', 11);
        $live = $this->row('tt_content', 11);
        self::assertSame('WS two header', $live['header'], 'publish stage only: version is published');
        self::assertSame('New live text 11', $live['bodytext'], 'publish stage only: live edit survives');

        // Conflict blocks publish
        $this->user->setWorkspace(1);
        $this->process(['tt_content' => [10 => ['header' => 'WS again']]]);
        $this->inLive(['tt_content' => [10 => ['header' => 'Live again']]]);
        $this->assertPublishBlocked(1, 'tt_content', 10, 'conflict blocks publish');

        // Unverifiable version
        $this->process(['tt_content' => [11 => ['bodytext' => 'WS text 11']]]);
        $version = $this->versionUid(1, 'tt_content', 11);
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_history')->delete('sys_history', ['recuid' => $version, 'tablename' => 'tt_content']);
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->update('tt_content', [VersionStateRepository::COLUMN => null], ['uid' => $version]);
        $this->assertPublishBlocked(1, 'tt_content', 11, 'unverifiable version');

        // Live changed without DataHandler just before publish
        $this->process(['pages' => [2 => ['title' => 'WS title']]]);
        self::assertSame([], $this->get(VersionStateRepository::class)->find('pages', $this->versionUid(1, 'pages', 2))->conflicts, 'pages:2 shows no conflict before the SQL update');
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['title' => 'SQL title'], ['uid' => 2]);
        $this->assertPublishBlocked(1, 'pages', 2, 'live changed without DataHandler just before publish');

        // Conflicting inline child blocks its parent, unrelated records are published
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_workspace')
            ->update('sys_workspace', ['publish_access' => 0], ['uid' => 2]);
        $this->user->setWorkspace(2);
        $this->process(['tt_content' => [10 => ['header' => 'WS two parent'], 13 => ['header' => 'WS two unrelated']]]);
        $this->process(['sys_file_reference' => [1 => ['title' => 'WS two caption']]]);
        $this->inLive(['sys_file_reference' => [1 => ['title' => 'Live caption two']]]);
        $this->inLive(['tt_content' => [10 => ['bodytext' => 'Live text three']]]);
        $parentVersion = $this->versionUid(2, 'tt_content', 10);
        $parentVersionBodytext = $this->row('tt_content', $parentVersion)['bodytext'];
        $commands = $this->get(WorkspaceService::class)->getCmdArrayForPublishWS(2);
        self::assertSame(['tt_content:10', 'sys_file_reference:1', 'tt_content:11', 'pages:2'], array_keys($this->publishOutcomes()), 'one publish outcome per blocked record so far, inline child of tt_content:10 included');
        $this->user->setAndSaveSessionData(PublishOutcomeNotifier::SESSION_KEY, null);
        $this->process([], $commands);
        self::assertSame('Live again', $this->row('tt_content', 10)['header'], 'conflicting inline child: parent tt_content:10 is not published');
        self::assertSame('Live caption two', $this->row('sys_file_reference', 1)['title'], 'conflicting inline child: child sys_file_reference:1 is not published');
        self::assertSame('WS two parent', $this->row('tt_content', $parentVersion)['header'], 'conflicting inline child: parent version stays in the workspace');
        self::assertSame($parentVersionBodytext, $this->row('tt_content', $parentVersion)['bodytext'], 'conflicting inline child: blocked parent version gets no live values');
        self::assertSame('WS two unrelated', $this->row('tt_content', 13)['header'], 'conflicting inline child: unrelated tt_content:13 is published');

        // Blocked publishes are logged and reported to the publishing user
        $childLog = $this->blockedPublishLog('sys_file_reference', 1);
        self::assertSame('title', $childLog['fields'] ?? null, 'log of blocked child names its conflicting field');
        self::assertSame('Workspace two', $childLog['workspace'] ?? null, 'log of blocked child names the workspace');
        self::assertSame('sys_file_reference:1', $this->blockedPublishLog('tt_content', 10)['blockedBy'] ?? null, 'log of blocked parent names the blocking child');
        $childTitle = BackendUtility::getRecordTitle('sys_file_reference', $this->row('sys_file_reference', 1));
        $outcomes = $this->publishOutcomes();
        self::assertCount(2, $outcomes, 'one publish outcome per blocked record');
        self::assertSame(
            ['kind' => 'blocked', 'key' => 'sys_file_reference:1', 'record' => $childTitle, 'workspace' => 'Workspace two', 'fields' => [$this->fieldLabel('sys_file_reference', 'title')], 'unverifiable' => false, 'blockedBy' => ''],
            $outcomes['sys_file_reference:1'] ?? null,
            'publish outcome of the blocked child names record, workspace and conflicting field by its label'
        );
        self::assertSame(
            ['kind' => 'blocked', 'key' => 'tt_content:10', 'record' => 'Live again', 'workspace' => 'Workspace two', 'fields' => [], 'unverifiable' => false, 'blockedBy' => $childTitle],
            $outcomes['tt_content:10'] ?? null,
            'publish outcome of the blocked parent names the blocking child'
        );
        self::assertFalse($this->get(FlashMessageService::class)->getMessageQueueByIdentifier(FlashMessageQueue::NOTIFICATION_QUEUE)->count() > 0, 'blocked publishes enqueue no notification');

        // Auto-publish: blocked versions of workspace 1 stay and are logged
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_workspace')
            ->update('sys_workspace', ['publish_time' => 1], ['uid' => 1]);
        $headerBefore = $this->row('tt_content', 10)['header'];
        (new CommandTester($this->get(AutoPublishCommand::class)))->execute([]);
        self::assertSame($headerBefore, $this->row('tt_content', 10)['header'], 'auto-publish: conflicting tt_content:10 is not published');
        self::assertSame('Workspace one', $this->blockedPublishLog('tt_content', 10)['workspace'] ?? null, 'auto-publish: block of tt_content:10 is logged');
        self::assertTrue($this->blockedPublishLog('tt_content', 11)['unverifiable'] ?? false, 'auto-publish: unverifiable tt_content:11 is logged as such');
    }

    #[Test]
    public function workspaceAllowingConflictsPublishesOverThem(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Scenario.csv');
        $this->user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->user);
        $this->process(['sys_workspace' => ['NEW1' => ['pid' => 0, 'title' => 'Workspace three']]]);
        $newWorkspace = $this->get(ConnectionPool::class)->getConnectionForTable('sys_workspace')
            ->executeQuery("SELECT * FROM sys_workspace WHERE title = 'Workspace three'")->fetchAssociative();
        self::assertSame(0, (int)$newWorkspace['tx_workspacesguard_allow_conflicts'], 'a new workspace does not allow publishing over conflicts');

        $this->get(ConnectionPool::class)->getConnectionForTable('sys_workspace')
            ->update('sys_workspace', ['tx_workspacesguard_allow_conflicts' => 1], ['uid' => 1]);
        $this->user->setWorkspace(1);
        $this->process(['tt_content' => [10 => ['header' => 'WS header'], 11 => ['bodytext' => 'WS text 11']]]);
        $this->process(['sys_file_reference' => [1 => ['title' => 'WS caption']]]);
        $this->inLive(['tt_content' => [10 => ['header' => 'Live header', 'bodytext' => 'Live text two'], 11 => ['header' => 'Live header 11']]]);
        $this->inLive(['sys_file_reference' => [1 => ['title' => 'Live caption two']]]);
        $version = $this->versionUid(1, 'tt_content', 11);
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_history')->delete('sys_history', ['recuid' => $version, 'tablename' => 'tt_content']);
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->update('tt_content', [VersionStateRepository::COLUMN => null], ['uid' => $version]);

        $captionTitle = BackendUtility::getRecordTitle('sys_file_reference', $this->row('sys_file_reference', 1));
        $this->process([], $this->get(WorkspaceService::class)->getCmdArrayForPublishWS(1));

        self::assertSame(
            [
                'sys_file_reference:1' => ['kind' => 'overridden', 'key' => 'sys_file_reference:1', 'record' => $captionTitle, 'workspace' => 'Workspace one', 'fields' => [$this->fieldLabel('sys_file_reference', 'title')], 'unverifiable' => false, 'blockedBy' => ''],
                'tt_content:10' => ['kind' => 'overridden', 'key' => 'tt_content:10', 'record' => 'Live header', 'workspace' => 'Workspace one', 'fields' => [$this->fieldLabel('tt_content', 'header')], 'unverifiable' => false, 'blockedBy' => ''],
                'tt_content:11' => ['kind' => 'overridden', 'key' => 'tt_content:11', 'record' => 'Live header 11', 'workspace' => 'Workspace one', 'fields' => [], 'unverifiable' => true, 'blockedBy' => ''],
            ],
            $this->sorted($this->publishOutcomes()),
            'one publish outcome per overridden record with its title, workspace and overwritten fields'
        );

        $live = $this->row('tt_content', 10);
        self::assertSame('WS header', $live['header'], 'conflict: workspace value of the conflicting field is published');
        self::assertSame('Live text two', $live['bodytext'], 'conflict: live edit of an untouched field survives');
        self::assertSame('WS caption', $this->row('sys_file_reference', 1)['title'], 'conflicting inline child sys_file_reference:1 is published with its parent');
        $live = $this->row('tt_content', 11);
        self::assertSame('Second', $live['header'], 'unverifiable: version value is published over the live change');
        self::assertSame('WS text 11', $live['bodytext'], 'unverifiable: workspace change is published');

        foreach (['tt_content' => 10, 'sys_file_reference' => 1] as $table => $uid) {
            $log = $this->publishLog($table, $uid, SystemLogErrorClassification::WARNING);
            self::assertSame('Workspace one', $log['workspace'] ?? null, 'warning for ' . $table . ':' . $uid . ' names the workspace');
            self::assertSame($table === 'tt_content' ? 'header' : 'title', $log['fields'] ?? null, 'warning for ' . $table . ':' . $uid . ' names the overwritten field');
        }
        $log = $this->publishLog('tt_content', 11, SystemLogErrorClassification::WARNING);
        self::assertSame('Workspace one', $log['workspace'] ?? null, 'warning for unverifiable tt_content:11 names the workspace');
        self::assertTrue($log['unverifiable'] ?? false, 'warning for unverifiable tt_content:11 states the unknown changes');
    }

    #[Test]
    public function guardsVersionsCoreCreatesOrChangesWithoutSave(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Scenario.csv');
        $this->user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->user);
        $this->user->setWorkspace(1);

        // Inline child core versions together with its parent
        $this->process(['tt_content' => [10 => ['header' => 'WS header']]]);
        $this->inLive(['sys_file_reference' => [1 => ['title' => 'Live caption new']]]);
        $this->publish(1, 'tt_content', 10);
        self::assertSame([], $this->publishOutcomes(), 'inline child versioned by core with its parent blocks nothing');
        self::assertSame('WS header', $this->row('tt_content', 10)['header'], 'inline child versioned by core: parent tt_content:10 is published');
        self::assertSame('Live caption new', $this->row('sys_file_reference', 1)['title'], 'inline child versioned by core: live edit of sys_file_reference:1 survives the publish');

        // Moving a changed version keeps its conflict
        $this->process(['tt_content' => [11 => ['header' => 'WS header 11']]]);
        $this->inLive(['tt_content' => [11 => ['header' => 'Live header 11']]]);
        $this->process([], ['tt_content' => [11 => ['move' => -13]]]);
        self::assertNotNull($this->get(ConflictingVersions::class)->findOne('tt_content', 11, 1), 'moved conflicting version of tt_content:11 is listed');
        $this->assertPublishBlocked(1, 'tt_content', 11, 'moved conflicting version');

        // A version created by a move keeps live edits
        $this->process([], ['tt_content' => [13 => ['move' => 1]]]);
        $this->inLive(['tt_content' => [13 => ['bodytext' => 'Live text 13']]]);
        $this->publish(1, 'tt_content', 13);
        self::assertSame('Live text 13', $this->row('tt_content', 13)['bodytext'], 'version created by a move: live edit of tt_content:13 survives the publish');

        // A version published for another live record is not touched
        $this->process(['tt_content' => [13 => ['header' => 'WS header 13']]]);
        $otherVersion = $this->versionUid(1, 'tt_content', 13);
        $otherVersionBefore = $this->row('tt_content', $otherVersion);
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], ['tt_content' => [10 => ['version' => ['action' => 'publish', 'swapWith' => $otherVersion]]]], $this->user);
        $dataHandler->process_cmdmap();
        self::assertNotSame([], $dataHandler->errorLog, 'core refuses to publish the version of tt_content:13 over tt_content:10');
        self::assertSame($otherVersionBefore['bodytext'], $this->row('tt_content', $otherVersion)['bodytext'], 'version of tt_content:13 gets no values of tt_content:10');
    }

    #[Test]
    public function publishingTheWholeWorkspaceProcessesEveryBatch(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Scenario.csv');
        $this->user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->user);
        $this->user->setWorkspace(2);
        $this->process(['tt_content' => [11 => ['header' => 'WS two header']]]);
        $this->inLive(['tt_content' => [11 => ['header' => 'Live header']]]);
        $newRecords = [];
        for ($i = 1; $i <= self::MASS_PUBLISH_BATCH_SIZE; $i++) {
            $newRecords['NEW' . $i] = ['pid' => 1, 'CType' => 'text', 'header' => 'New ' . $i];
        }
        $this->process(['tt_content' => $newRecords]);

        $result = $this->publishWholeWorkspace(true);
        self::assertFalse($result['error'], 'mass publish: init reports no error');
        self::assertGreaterThan(self::MASS_PUBLISH_BATCH_SIZE, $result['total'], 'mass publish: workspace 2 holds more versions than one batch');
        $total = $result['total'];
        $conflictPosition = array_search('tt_content:11', $this->massPublishOrder(), true);
        self::assertIsInt($conflictPosition, 'mass publish: conflicting tt_content:11 is queued');
        self::assertLessThan($total - self::MASS_PUBLISH_BATCH_SIZE, $conflictPosition, 'mass publish: another batch follows the one with conflicting tt_content:11');
        $calls = 0;
        do {
            $result = $this->publishWholeWorkspace(false);
            self::assertFalse($result['error'], 'mass publish: batch ' . ++$calls . ' reports no error');
        } while ($result['processed'] < $total && $calls <= $total);

        self::assertSame('Live header', $this->row('tt_content', 11)['header'], 'mass publish: conflicting tt_content:11 is not published');
        self::assertSame('WS two header', $this->row('tt_content', $this->versionUid(2, 'tt_content', 11))['header'], 'mass publish: version of tt_content:11 stays in workspace 2');
        $published = (int)$this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->executeQuery(
            "SELECT COUNT(*) FROM tt_content WHERE t3ver_wsid = 0 AND header LIKE 'New %'"
        )->fetchOne();
        self::assertSame(self::MASS_PUBLISH_BATCH_SIZE, $published, 'mass publish: every new record is published');
    }

    /**
     * Records queued by "publish whole workspace" as "table:uid", in the
     * order core publishes them. Core stores one command map, or since
     * TYPO3 14.3.14 a list of command maps, in the user session.
     *
     * @return list<string>
     */
    private function massPublishOrder(): array
    {
        $queued = $this->user->getSessionData('workspaceMassAction') ?? [];
        $commandMaps = array_is_list($queued) ? $queued : [$queued];
        $order = [];
        foreach ($commandMaps as $commandMap) {
            foreach ($commandMap as $table => $commands) {
                foreach (array_keys($commands) as $uid) {
                    $order[] = $table . ':' . $uid;
                }
            }
        }
        return $order;
    }

    /**
     * One call of "publish whole workspace" as the workspaces module sends it
     * to the ajax route workspace_dispatch, whose call payload differs per
     * TYPO3 version.
     *
     * @return array{total: int, processed: int, error: mixed}
     */
    private function publishWholeWorkspace(bool $init): array
    {
        $call = (new Typo3Version())->getMajorVersion() >= 14
            ? ['method' => 'publishEntireWorkspace']
            : ['action' => 'MassActions', 'method' => 'publishWorkspace'];
        $call['data'] = [['init' => $init]];
        $target = $this->get(Router::class)->getRoute('ajax_workspace_dispatch')->getOption('target');
        [$controllerClass, $method] = explode('::', $target);
        $body = (new StreamFactory())->createStream((string)json_encode([$call]));
        $body->rewind();
        $request = (new ServerRequest('https://localhost/typo3/ajax/workspace/dispatch', 'POST'))->withBody($body);
        self::assertTrue(class_exists($controllerClass), 'workspace_dispatch targets an existing controller');
        $dispatch = [GeneralUtility::makeInstance($controllerClass), $method];
        self::assertIsCallable($dispatch, 'workspace_dispatch targets a public method');
        $response = $dispatch($request);
        self::assertInstanceOf(ResponseInterface::class, $response, 'workspace_dispatch returns a response');
        $results = json_decode((string)$response->getBody(), true);
        self::assertSame(200, $response->getStatusCode(), 'mass publish: dispatch succeeds');
        return $results[0]['result'];
    }

    /**
     * The publish outcomes in the session of the user, by record key.
     *
     * @return array<string, array<string, mixed>>
     */
    private function publishOutcomes(): array
    {
        $outcomes = [];
        foreach ($this->user->getSessionData(PublishOutcomeNotifier::SESSION_KEY) ?: [] as $outcome) {
            $outcomes[$outcome['key']] = $outcome;
        }
        return $outcomes;
    }

    /**
     * @template T of array
     * @param T $array
     * @return T
     */
    private function sorted(array $array): array
    {
        ksort($array);
        return $array;
    }

    private function fieldLabel(string $table, string $field): string
    {
        return $GLOBALS['LANG']->sL($GLOBALS['TCA'][$table]['columns'][$field]['label']);
    }

    /**
     * Data of the latest blocked publish log entry of a record.
     *
     * @return array<string, mixed>
     */
    private function blockedPublishLog(string $table, int $uid): array
    {
        return $this->publishLog($table, $uid, SystemLogErrorClassification::USER_ERROR);
    }

    /**
     * Data of the latest publish log entry of a record with the given error level.
     *
     * @return array<string, mixed>
     */
    private function publishLog(string $table, int $uid, int $error): array
    {
        $logData = $this->get(ConnectionPool::class)->getConnectionForTable('sys_log')->executeQuery(
            'SELECT log_data FROM sys_log WHERE tablename = ? AND recuid = ? AND action = ? AND error = ? ORDER BY uid DESC',
            [$table, $uid, DatabaseAction::PUBLISH, $error]
        )->fetchOne();
        return is_string($logData) ? json_decode($logData, true) : [];
    }

    private function assertPublishBlocked(int $workspace, string $table, int $liveUid, string $case): DataHandler
    {
        $versionUid = $this->versionUid($workspace, $table, $liveUid);
        $liveBefore = $this->row($table, $liveUid);
        $versionBefore = $this->row($table, $versionUid);

        $this->user->setWorkspace($workspace);
        $dataHandler = $this->process([], [$table => [$liveUid => ['version' => ['action' => 'publish', 'swapWith' => $versionUid]]]]);

        self::assertSame($liveBefore, $this->row($table, $liveUid), $case . ': live ' . $table . ':' . $liveUid . ' is unchanged');
        $versionAfter = $this->row($table, $versionUid);
        unset($versionBefore[VersionStateRepository::COLUMN], $versionAfter[VersionStateRepository::COLUMN]);
        self::assertSame($versionBefore, $versionAfter, $case . ': version ' . $table . ':' . $versionUid . ' stays unchanged in the workspace');
        return $dataHandler;
    }

    /**
     * @param array<string, array<int, array<string, mixed>>> $data
     */
    private function inLive(array $data): void
    {
        $workspace = $this->user->workspace;
        $this->user->setWorkspace(0);
        $this->process($data);
        $this->user->setWorkspace($workspace);
    }

    private function publish(int $workspace, string $table, int $liveUid): DataHandler
    {
        $this->user->setWorkspace($workspace);
        return $this->process([], [$table => [$liveUid => ['version' => ['action' => 'publish', 'swapWith' => $this->versionUid($workspace, $table, $liveUid)]]]]);
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     * @param array<string, array<int|string, array<string, mixed>>> $commands
     */
    private function process(array $data, array $commands = []): DataHandler
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, $commands, $this->user);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();
        self::assertSame([], $dataHandler->errorLog, 'DataHandler errors');
        return $dataHandler;
    }

    private function versionUid(int $workspace, string $table, int $liveUid): int
    {
        return (int)BackendUtility::getWorkspaceVersionOfRecord($workspace, $table, $liveUid, 'uid')['uid'];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $table, int $uid): array
    {
        return $this->get(ConnectionPool::class)->getConnectionForTable($table)
            ->executeQuery('SELECT * FROM ' . $table . ' WHERE uid = ?', [$uid])->fetchAssociative() ?: [];
    }
}
