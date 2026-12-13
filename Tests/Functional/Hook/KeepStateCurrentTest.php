<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional\Hook;

use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Model\VersionState;
use R3H6\WorkspacesGuard\Domain\Repository\VersionStateRepository;
use R3H6\WorkspacesGuard\Domain\Service\VersionStateService;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class KeepStateCurrentTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['r3h6/workspaces-guard'];

    private BackendUserAuthentication $user;

    #[Test]
    public function stateFollowsWorkspaceAndLiveEdits(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Scenario.csv');
        $this->user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->user);

        $this->user->setWorkspace(1);
        $this->process(['tt_content' => [10 => ['header' => 'WS one']]]);
        $version = $this->versionUid(1, 10);
        self::assertSame(['header' => 'Intro'], $this->state($version)->changed, 'first change records the original');
        self::assertSame([], $this->state($version)->conflicts, 'first change has no conflict');

        $this->process(['tt_content' => [$version => ['header' => 'WS two']]]);
        self::assertSame(['header' => 'Intro'], $this->state($version)->changed, 'later changes keep the original');

        $this->process(['tt_content' => [$version => ['bodytext' => 'WS text']]]);
        $this->process(['tt_content' => [$version => ['bodytext' => 'Live text']]]);
        self::assertArrayNotHasKey('bodytext', $this->state($version)->changed, 'field set back to its original is not changed');

        $this->process(['tt_content' => [$version => ['categories' => '2']]]);
        $changed = $this->state($version)->changed;
        ksort($changed);
        self::assertSame(['categories' => '1', 'header' => 'Intro'], $changed, 'category replaced in the workspace');
        self::assertSame([], $this->state($version)->conflicts, 'workspace changes alone have no conflict');

        $this->user->setWorkspace(0);
        $this->process(['tt_content' => [10 => ['bodytext' => 'New live text']]]);
        self::assertSame([], $this->state($version)->conflicts, 'live change of a field the workspace did not change');
        $this->process(['tt_content' => [10 => ['header' => 'Live header']]]);
        self::assertSame(['header'], $this->state($version)->conflicts, 'live record saved: conflict without running a command');
        self::assertNull($this->state(10), 'live record has no conflict state');

        $this->user->setWorkspace(1);
        $this->process(['tt_content' => [$version => ['subheader' => 'WS one sub']]]);
        $this->user->setWorkspace(2);
        $this->process(['tt_content' => [10 => ['subheader' => 'WS two sub']]]);
        self::assertNotContains('subheader', $this->state($version)->conflicts, 'other workspace changed the same field, not published yet');
        $this->process([], ['tt_content' => [10 => ['version' => ['action' => 'publish', 'swapWith' => $this->versionUid(2, 10)]]]]);
        self::assertContains('subheader', $this->state($version)->conflicts, 'other workspace published');
        self::assertNull($this->state(10), 'published live record has no conflict state');

        $this->get(ConnectionPool::class)->getConnectionForTable('sys_history')->delete('sys_history', ['recuid' => $version, 'tablename' => 'tt_content']);
        $this->get(VersionStateService::class)->recompute('tt_content', $version);
        self::assertSame('Intro', $this->state($version)->changed['header'] ?? 'missing', 'original survives deleting the history of the version');
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     * @param array<string, array<int|string, array<string, mixed>>> $commands
     */
    private function process(array $data, array $commands = []): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, $commands, $this->user);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();
        self::assertSame([], $dataHandler->errorLog, 'DataHandler errors');
    }

    private function versionUid(int $workspace, int $liveUid): int
    {
        return (int)BackendUtility::getWorkspaceVersionOfRecord($workspace, 'tt_content', $liveUid, 'uid')['uid'];
    }

    private function state(int $uid): ?VersionState
    {
        return $this->get(VersionStateRepository::class)->find('tt_content', $uid);
    }
}
