<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional\ContextMenu;

use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\ContextMenu\ResolveConflictsItemProvider;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ResolveConflictsItemProviderTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['r3h6/workspaces-guard'];

    #[Test]
    public function offersResolvingOnlyForBlockedVersionsOfTheCurrentWorkspace(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Scenario.csv');
        $user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);
        $user->setWorkspace(1);
        $this->process($user, ['tt_content' => [10 => ['header' => 'WS A'], 11 => ['header' => 'WS B']]]);
        $user->setWorkspace(0);
        $this->process($user, ['tt_content' => [10 => ['header' => 'Live A']]]);
        $versionOfA = (int)BackendUtility::getWorkspaceVersionOfRecord(1, 'tt_content', 10, 'uid')['uid'];

        self::assertFalse($this->offersResolving('tt_content', 10), 'no item in live for conflicting A');
        $user->setWorkspace(1);
        self::assertTrue($this->offersResolving('tt_content', 10), 'item for conflicting A (live uid) in workspace 1');
        self::assertTrue($this->offersResolving('tt_content', $versionOfA), 'item for conflicting A (version uid) in workspace 1');
        self::assertFalse($this->offersResolving('tt_content', 11), 'no item for B without conflict');
        self::assertFalse($this->offersResolving('be_groups', 1), 'no item for a table without workspaces');
        $user->setWorkspace(2);
        self::assertFalse($this->offersResolving('tt_content', 10), 'no item for A in workspace 2');
    }

    private function offersResolving(string $table, int $uid): bool
    {
        $provider = $this->get(ResolveConflictsItemProvider::class);
        $provider->setContext($table, (string)$uid);
        return $provider->canHandle() && array_key_exists('workspacesguardResolve', $provider->addItems([]));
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
