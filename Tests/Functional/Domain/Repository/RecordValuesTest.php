<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional\Domain\Repository;

use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Repository\RecordValues;
use R3H6\WorkspacesGuard\Domain\Service\ComparableFieldsFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RecordValuesTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['r3h6/workspaces-guard'];

    #[Test]
    public function resolvesRelationFieldsToLiveUidLists(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Scenario.csv');
        $user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);
        $fields = $this->get(ComparableFieldsFactory::class)->forTable('tt_content');
        $recordValues = $this->get(RecordValues::class);

        $live = $recordValues->of('tt_content', 10, $fields);
        self::assertSame('Intro', $live['header'], 'live header');
        self::assertSame('0', $live['hidden'], 'integer value as string');
        self::assertSame('1', $live['image'], 'live file references');
        self::assertSame('1', $live['categories'], 'live categories');

        $user->setWorkspace(1);
        $this->process(['tt_content' => [10 => ['header' => 'WS header']]]);
        $versionUid = (int)BackendUtility::getWorkspaceVersionOfRecord(1, 'tt_content', 10, 'uid')['uid'];
        $version = $recordValues->of('tt_content', $versionUid, $fields);
        self::assertSame('WS header', $version['header'], 'version header');
        self::assertSame('1', $version['image'], 'fresh version: file reference version maps to live uid');
        self::assertSame('1', $version['categories'], 'fresh version: same categories as live');

        $this->process(['tt_content' => [10 => ['categories' => '2']]]);
        self::assertSame('2', $recordValues->of('tt_content', $versionUid, $fields)['categories'], 'category replaced in the workspace');
        self::assertSame('1', $recordValues->of('tt_content', 10, $fields)['categories'], 'live categories unchanged by the workspace');

        $this->process([], ['sys_file_reference' => [1 => ['delete' => 1]]]);
        self::assertSame('', $recordValues->of('tt_content', $versionUid, $fields)['image'], 'file reference deleted in the workspace');
        self::assertSame('1', $recordValues->of('tt_content', 10, $fields)['image'], 'live file reference kept');

        $user->setWorkspace(0);
        $this->process(['tt_content' => [10 => ['categories' => '2,1']]]);
        self::assertSame('2,1', $recordValues->of('tt_content', 10, $fields)['categories'], 'live categories in relation order');
        self::assertSame('2', $recordValues->of('tt_content', $versionUid, $fields)['categories'], 'version categories unchanged by live');
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     * @param array<string, array<int|string, array<string, mixed>>> $commands
     */
    private function process(array $data, array $commands = []): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, $commands);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();
        self::assertSame([], $dataHandler->errorLog, 'DataHandler errors');
    }
}
