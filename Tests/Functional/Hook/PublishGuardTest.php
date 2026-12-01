<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional\Hook;

use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Repository\VersionStateRepository;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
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
        $notifications = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier(FlashMessageQueue::NOTIFICATION_QUEUE);
        $notifications->getAllMessagesAndFlush();
        $this->process([], $commands, true);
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
        $messages = $notifications->getAllMessagesAndFlush();
        self::assertCount(2, $messages, 'one notification per blocked record');
        $childTitle = BackendUtility::getRecordTitle('sys_file_reference', $this->row('sys_file_reference', 1));
        $fieldLabel = $GLOBALS['LANG']->sL($GLOBALS['TCA']['sys_file_reference']['columns']['title']['label']);
        $childMessage = implode("\n", array_map(static fn($message): string => $message->getMessage(), $messages));
        self::assertStringContainsString($childTitle, $childMessage, 'notification names the blocked record');
        self::assertStringContainsString('Workspace two', $childMessage, 'notification names the workspace');
        self::assertStringContainsString($fieldLabel, $childMessage, 'notification names the conflicting field by its label');

        // Auto-publish: blocked versions of workspace 1 stay and are logged
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_workspace')
            ->update('sys_workspace', ['publish_time' => 1], ['uid' => 1]);
        $headerBefore = $this->row('tt_content', 10)['header'];
        (new CommandTester($this->get(AutoPublishCommand::class)))->execute([]);
        self::assertSame($headerBefore, $this->row('tt_content', 10)['header'], 'auto-publish: conflicting tt_content:10 is not published');
        self::assertSame('Workspace one', $this->blockedPublishLog('tt_content', 10)['workspace'] ?? null, 'auto-publish: block of tt_content:10 is logged');
        self::assertTrue($this->blockedPublishLog('tt_content', 11)['unverifiable'] ?? false, 'auto-publish: unverifiable tt_content:11 is logged as such');
    }

    /**
     * Data of the latest blocked publish log entry of a record.
     *
     * @return array<string, mixed>
     */
    private function blockedPublishLog(string $table, int $uid): array
    {
        $logData = $this->get(ConnectionPool::class)->getConnectionForTable('sys_log')->executeQuery(
            'SELECT log_data FROM sys_log WHERE tablename = ? AND recuid = ? AND action = ? AND error = ? ORDER BY uid DESC',
            [$table, $uid, DatabaseAction::PUBLISH, SystemLogErrorClassification::USER_ERROR]
        )->fetchOne();
        return is_string($logData) ? json_decode($logData, true) : [];
    }

    private function assertPublishBlocked(int $workspace, string $table, int $liveUid, string $case): DataHandler
    {
        $versionUid = $this->versionUid($workspace, $table, $liveUid);
        $liveBefore = $this->row($table, $liveUid);
        $versionBefore = $this->row($table, $versionUid);

        $this->user->setWorkspace($workspace);
        $dataHandler = $this->process([], [$table => [$liveUid => ['version' => ['action' => 'publish', 'swapWith' => $versionUid]]]], true);

        self::assertSame($liveBefore, $this->row($table, $liveUid), $case . ': live ' . $table . ':' . $liveUid . ' is unchanged');
        $versionAfter = $this->row($table, $versionUid);
        unset($versionBefore[VersionStateRepository::COLUMN], $versionAfter[VersionStateRepository::COLUMN]);
        self::assertSame($versionBefore, $versionAfter, $case . ': version ' . $table . ':' . $versionUid . ' stays unchanged in the workspace');
        return $dataHandler;
    }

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

    private function process(array $data, array $commands = [], bool $expectErrors = false): DataHandler
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, $commands, $this->user);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();
        if (!$expectErrors) {
            self::assertSame([], $dataHandler->errorLog, 'DataHandler errors');
        }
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
