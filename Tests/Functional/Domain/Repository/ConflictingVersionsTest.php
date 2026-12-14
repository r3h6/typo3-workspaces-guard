<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional\Domain\Repository;

use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Model\ConflictingVersion;
use R3H6\WorkspacesGuard\Domain\Repository\ConflictingVersions;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ConflictingVersionsTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['r3h6/workspaces-guard'];

    #[Test]
    public function listsBlockedVersionsTheUserMaySee(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Scenario.csv');
        $admin = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($admin);
        foreach ([1 => 10, 2 => 11] as $workspace => $uid) {
            $admin->setWorkspace($workspace);
            $this->process($admin, ['tt_content' => [$uid => ['header' => 'WS ' . $workspace]]]);
            $admin->setWorkspace(0);
            $this->process($admin, ['tt_content' => [$uid => ['header' => 'Live ' . $workspace]]]);
        }
        $admin->setWorkspace(0);
        $this->process($admin, ['tt_content' => [13 => ['header' => 'Live only']]]);
        $repository = $this->get(ConflictingVersions::class);

        foreach ([0 => [], 1 => ['1:tt_content:10'], 2 => ['2:tt_content:11']] as $workspace => $expected) {
            $admin->setWorkspace($workspace);
            self::assertSame($expected, $this->keys($repository->findFor($admin)), 'admin in workspace ' . $workspace . ' sees the conflicting versions of that workspace only');
            $editor = $this->enterWorkspace(2, $workspace);
            self::assertSame($expected, $this->keys($repository->findFor($editor)), 'editor in workspace ' . $workspace . ' sees the conflicting versions of that workspace only');
        }

        $this->get(ConnectionPool::class)->getConnectionForTable('sys_workspace')->update('sys_workspace', ['members' => ''], ['uid' => 2]);
        $editor = $this->setUpBackendUser(2);
        $editor->workspace = 2;
        self::assertSame([], $this->keys($repository->findFor($editor)), 'editor in workspace 2 without access to workspace 2');

        $groups = $this->get(ConnectionPool::class)->getConnectionForTable('be_groups');
        $groups->update('be_groups', ['tables_select' => 'pages', 'tables_modify' => 'pages'], ['uid' => 1]);
        $editor = $this->enterWorkspace(2, 1);
        self::assertSame([], $this->keys($repository->findFor($editor)), 'editor in workspace 1 without access to tt_content');
        $groups->update('be_groups', ['tables_select' => 'pages,tt_content,sys_file_reference,sys_category', 'tables_modify' => 'pages,tt_content,sys_file_reference'], ['uid' => 1]);

        $groups->update('be_groups', ['allowed_languages' => '1'], ['uid' => 1]);
        $editor = $this->enterWorkspace(2, 1);
        self::assertSame([], $this->keys($repository->findFor($editor)), 'editor in workspace 1 without access to the default language');
        $groups->update('be_groups', ['allowed_languages' => ''], ['uid' => 1]);

        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['perms_group' => 0], ['uid' => 1]);
        $editor = $this->enterWorkspace(2, 1);
        self::assertSame([], $this->keys($repository->findFor($editor)), 'editor in workspace 1 who cannot see page 1');

        $admin->setWorkspace(2);
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], ['tt_content' => [11 => ['delete' => 1]]], $admin);
        $dataHandler->process_cmdmap();
        self::assertSame([], $dataHandler->errorLog, 'DataHandler errors deleting tt_content:11 in workspace 2');
        self::assertSame([], $this->keys($repository->findFor($admin)), 'conflicting version of tt_content:11 turned into a delete placeholder is not listed');

        $this->get(ConnectionPool::class)->getConnectionForTable('sys_category')->insert('sys_category', ['uid' => 3, 'pid' => 0, 'title' => 'Root category']);
        $admin->setWorkspace(1);
        $this->process($admin, ['sys_category' => [3 => ['title' => 'WS root category']]]);
        $admin->setWorkspace(0);
        $this->process($admin, ['sys_category' => [3 => ['title' => 'Live root category']]]);
        $editor = $this->enterWorkspace(2, 1);
        self::assertSame(['1:sys_category:3'], $this->keys($repository->findFor($editor)), 'editor in workspace 1 who cannot see page 1 sees the conflicting version of sys_category:3 on the root level, as sys_category ignores the root level restriction');
    }

    private function enterWorkspace(int $userUid, int $workspace): BackendUserAuthentication
    {
        $user = $this->setUpBackendUser($userUid);
        $user->setWorkspace($workspace);
        self::assertSame($workspace, $user->workspace, 'backend user ' . $userUid . ' works in workspace ' . $workspace);
        return $user;
    }

    /**
     * @param list<ConflictingVersion> $versions
     * @return list<string>
     */
    private function keys(array $versions): array
    {
        $keys = array_map(static fn(ConflictingVersion $version): string => $version->workspaceId . ':' . $version->table . ':' . $version->liveUid, $versions);
        sort($keys);
        return $keys;
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     */
    private function process(BackendUserAuthentication $user, array $data): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, [], $user);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog, 'DataHandler errors');
    }
}
