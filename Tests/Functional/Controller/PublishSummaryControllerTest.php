<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Controller\PublishSummaryController;
use R3H6\WorkspacesGuard\Domain\Model\PublishOutcome;
use R3H6\WorkspacesGuard\EventListener\AddConflictsRoute;
use R3H6\WorkspacesGuard\Messaging\PublishOutcomeNotifier;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PublishSummaryControllerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['r3h6/workspaces-guard'];

    private BackendUserAuthentication $user;

    #[Test]
    public function summarizesThePublishOutcomesOnce(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Scenario.csv');
        $this->user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->user);
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_workspace')
            ->update('sys_workspace', ['tx_workspacesguard_allow_conflicts' => 1], ['uid' => 1]);
        self::assertNull($this->summary(), 'no summary before any publish');

        $this->createConflict(2, 11, 'Blocked record');
        $this->createConflict(1, 13, 'Overridden record');
        $this->publish(2, 11);
        $this->publish(1, 13);

        $summary = $this->summary();
        self::assertSame('error', $summary['severity'] ?? null, 'blocked and overridden records: severity error');
        self::assertStringContainsString('"Blocked record"', $summary['message'], 'summary names the blocked record');
        self::assertStringContainsString('Workspace two', $summary['message'], 'summary names the workspace of the blocked record');
        self::assertStringContainsString('"Overridden record"', $summary['message'], 'summary names the overridden record');
        self::assertStringContainsString('Workspace one', $summary['message'], 'summary names the workspace of the overridden record');
        self::assertLessThan(strpos($summary['message'], '"Overridden record"'), strpos($summary['message'], '"Blocked record"'), 'summary lists not published records first');
        self::assertSame((string)$this->get(UriBuilder::class)->buildUriFromRoute(AddConflictsRoute::route(), ['id' => 1]), $summary['conflictsUrl'], 'summary with blocked records links to the conflicts view of the page');
        self::assertNull($this->summary(), 'second call: summary is shown once');

        $this->createConflict(1, 10, 'Overridden again');
        $this->publish(1, 10);
        $summary = $this->summary();
        self::assertSame('warning', $summary['severity'] ?? null, 'only overridden records: severity warning');
        self::assertStringContainsString('"Overridden again"', $summary['message'], 'warning summary names the overridden record');
        self::assertNull($summary['conflictsUrl'], 'only overridden records: no link to the conflicts view');

        $outcomes = [];
        for ($i = 1; $i <= 12; $i++) {
            $outcomes[] = (new PublishOutcome(PublishOutcome::BLOCKED, 'tt_content:' . $i, 'Record ' . $i, 'Workspace one', ['Header'], false, ''))->toArray();
        }
        $this->user->setAndSaveSessionData(PublishOutcomeNotifier::SESSION_KEY, $outcomes);
        $message = $this->summary()['message'] ?? '';
        self::assertStringContainsString('"Record 10"', $message, '12 blocked records: the 10th is listed');
        self::assertStringNotContainsString('"Record 11"', $message, '12 blocked records: the 11th is not listed');
        self::assertStringContainsString('2 more', $message, '12 blocked records: the other 2 are counted');
    }

    private function createConflict(int $workspace, int $uid, string $liveHeader): void
    {
        $this->user->setWorkspace($workspace);
        $this->process(['tt_content' => [$uid => ['header' => 'WS ' . $uid]]]);
        $this->user->setWorkspace(0);
        $this->process(['tt_content' => [$uid => ['header' => $liveHeader]]]);
    }

    private function publish(int $workspace, int $uid): void
    {
        $this->user->setWorkspace($workspace);
        $versionUid = (int)BackendUtility::getWorkspaceVersionOfRecord($workspace, 'tt_content', $uid, 'uid')['uid'];
        $this->process([], ['tt_content' => [$uid => ['version' => ['action' => 'publish', 'swapWith' => $versionUid]]]]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function summary(): ?array
    {
        $request = (new ServerRequest('https://localhost/typo3/ajax/workspaces-guard/publish-summary', 'GET'))
            ->withQueryParams(['id' => 1])
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $response = $this->get(PublishSummaryController::class)->handleRequest($request);
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'), 'summary is JSON');
        return json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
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
}
