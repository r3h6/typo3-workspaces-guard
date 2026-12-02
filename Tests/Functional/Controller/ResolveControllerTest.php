<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use R3H6\WorkspacesGuard\Controller\ResolveController;
use R3H6\WorkspacesGuard\Domain\Repository\VersionStateRepository;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ResolveControllerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['r3h6/workspaces-guard'];

    #[Test]
    public function dialogShowsAndResolvesConflicts(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Scenario.csv');
        $admin = $this->enterBackend(1, 1);
        $this->process($admin, ['tt_content' => [10 => ['header' => 'WS header', 'subheader' => 'WS sub', 'header_layout' => '1', 'bodytext' => 'Live text 2']]]);
        $admin->setWorkspace(0);
        $this->process($admin, ['tt_content' => [10 => ['header' => 'Live header', 'subheader' => 'Live sub', 'header_layout' => '2', 'bodytext' => 'New text']]]);
        $admin->setWorkspace(1);
        $version = (int)BackendUtility::getWorkspaceVersionOfRecord(1, 'tt_content', 10, 'uid')['uid'];

        $body = (string)$this->dispatch(['table' => 'tt_content', 'uid' => $version])->getBody();
        foreach (['Intro', 'Live header', 'WS header', 'name="decisions[header]"', 'name="decisions[subheader]"'] as $expected) {
            self::assertStringContainsString($expected, $body, 'dialog for tt_content:' . $version . ' shows ' . $expected);
        }
        foreach (['data-workspacesguard-merge="header"', 'name="chunks[header][0]"', 'id="decision-header-manual" data-merge-result-choice disabled', 'name="manual[header]" value="" data-merge-output'] as $expected) {
            self::assertStringContainsString($expected, $body, 'text field header is shown in the merge view: ' . $expected);
        }
        foreach (['id="decision-bodytext-manual" data-merge-result-choice>', 'name="manual[bodytext]" value="New text 2" data-merge-output'] as $expected) {
            self::assertStringContainsString($expected, $body, 'text field bodytext without conflict chunks has its merge result without JavaScript: ' . $expected);
        }
        self::assertStringNotContainsString('data-workspacesguard-merge="header_layout"', $body, 'select field header_layout is not shown in the merge view');
        $sections = $this->mergeSections($body);
        self::assertStringNotContainsString('data-merge-mode', $sections['header'], 'input field header has no rendered mode switch');
        self::assertStringContainsString('data-merge-mode="source"', $sections['bodytext'], 'rich-text field bodytext of CType textpic has the rendered mode switch');
        self::assertStringContainsString('<textarea class="form-control mt-1" name="manual[header_layout]"', $body, 'select field header_layout is shown with its values and edit manually');
        preg_match_all('/name="liveFingerprint\[(\w+)\]" value="(\w+)"/', $body, $matches);
        $liveFingerprints = array_combine($matches[1], $matches[2]);
        ksort($liveFingerprints);
        self::assertSame(['bodytext', 'header', 'header_layout', 'subheader'], array_keys($liveFingerprints), 'dialog posts the live value it shows of every field');

        $this->process($admin, ['tt_content' => [11 => ['bodytext' => '<p>Other <strong>words</strong></p>']]]);
        $admin->setWorkspace(0);
        $this->process($admin, ['tt_content' => [11 => ['bodytext' => '<p>Other text <img src="x" onerror="alert(1)"><script>alert(2)</script></p>']]]);
        $admin->setWorkspace(1);
        $richTextVersion = (int)BackendUtility::getWorkspaceVersionOfRecord(1, 'tt_content', 11, 'uid')['uid'];
        $section = $this->mergeSections((string)$this->dispatch(['table' => 'tt_content', 'uid' => $richTextVersion])->getBody())['bodytext'];
        self::assertSame(3, substr_count($section, '<iframe class="workspacesguard-preview" sandbox=""'), 'rich-text field bodytext of CType text renders three frames with an empty sandbox');
        preg_match_all('/srcdoc="([^"]*)"/', $section, $matches);
        $frames = array_map(static fn(string $srcdoc): string => html_entity_decode($srcdoc), $matches[1]);
        self::assertCount(3, $frames, 'rich-text field bodytext: workspace, result and live frame have a document');
        foreach (['onerror', '<script'] as $unsafe) {
            self::assertStringNotContainsString($unsafe, implode('', $frames), 'sanitized frames of bodytext contain no ' . $unsafe);
        }
        foreach (['<p>', '<strong>', '<mark>', 'merge-preview.css'] as $kept) {
            self::assertStringContainsString($kept, $frames[0], 'workspace frame of bodytext keeps ' . $kept);
        }
        self::assertStringContainsString('workspacesguard-placeholder', $frames[1], 'result frame of bodytext shows the undecided conflict as a placeholder');

        $body = (string)$this->dispatch(['table' => 'tt_content', 'uid' => 10])->getBody();
        self::assertStringContainsString('name="decisions[header]"', $body, 'dialog opened with the live uid shows the version of the current workspace');

        $body = (string)$this->dispatch(['table' => 'tt_content', 'uid' => $version, 'field' => 'header'])->getBody();
        self::assertStringContainsString('name="decisions[header]"', $body, 'single field dialog shows header');
        self::assertStringNotContainsString('name="decisions[subheader]"', $body, 'single field dialog hides subheader');

        $this->dispatch(['table' => 'tt_content', 'uid' => $version], [
            'decisions' => ['header' => 'manual', 'subheader' => 'workspace', 'header_layout' => 'live', 'bodytext' => 'manual'],
            'manual' => ['header' => 'WS header Live header', 'bodytext' => 'New text 2'],
            'liveFingerprint' => ['header' => str_repeat('0', 64)] + $liveFingerprints,
        ]);
        self::assertNotSame([], $this->get(VersionStateRepository::class)->find('tt_content', $version)->conflicts, 'decisions on an outdated live value resolve nothing');

        $this->dispatch(['table' => 'tt_content', 'uid' => $version], [
            'decisions' => ['header' => 'manual', 'subheader' => 'workspace', 'header_layout' => 'live', 'bodytext' => 'manual'],
            'liveFingerprint' => $liveFingerprints,
            'manual' => ['header' => 'WS header Live header', 'bodytext' => 'New text 2'],
            'chunks' => ['header' => ['both']],
        ]);
        self::assertSame([], $this->get(VersionStateRepository::class)->find('tt_content', $version)->conflicts, 'posted decisions resolve the conflicts');
        $row = BackendUtility::getRecord('tt_content', $version, 'header,header_layout', '', false);
        self::assertSame('WS header Live header', $row['header'], 'posted merge result writes the merged value');
        self::assertSame(2, (int)$row['header_layout'], 'posted take live writes the live value');

        $admin->setWorkspace(0);
        $this->process($admin, ['tt_content' => [10 => ['subheader' => 'Livesub2']]]);
        $this->enterBackend(2, 2);
        $body = (string)$this->dispatch(['table' => 'tt_content', 'uid' => $version])->getBody();
        self::assertStringContainsString('Workspace one', $body, 'read-only dialog names the workspace to switch to');
        self::assertStringNotContainsString('name="decisions[', $body, 'read-only dialog for an editor in workspace 2 has no decisions');
        self::assertStringContainsString('Livesub2', $body, 'read-only dialog shows the values to an editor who may read the version');

        $connectionPool = $this->get(ConnectionPool::class);
        $denials = [
            'editor without access to workspace 1' => ['sys_workspace', ['members' => ''], ['members' => 'be_users_2'], 1],
            'editor without access to tt_content' => ['be_groups', ['tables_select' => 'pages', 'tables_modify' => 'pages'], ['tables_select' => 'pages,tt_content,sys_file_reference,sys_category', 'tables_modify' => 'pages,tt_content,sys_file_reference'], 1],
            'editor who cannot see page 1' => ['pages', ['perms_group' => 0], ['perms_group' => 31], 1],
        ];
        foreach ($denials as $case => [$table, $denied, $restored, $uid]) {
            $connectionPool->getConnectionForTable($table)->update($table, $denied, ['uid' => $uid]);
            $this->enterBackend(2, 2);
            $body = (string)$this->dispatch(['table' => 'tt_content', 'uid' => $version])->getBody();
            self::assertStringNotContainsString('Livesub2', $body, $case . ': dialog shows no live value');
            self::assertStringNotContainsString('WS sub', $body, $case . ': dialog shows no workspace value');
            $connectionPool->getConnectionForTable($table)->update($table, $restored, ['uid' => $uid]);
        }
    }

    /**
     * @return array<string, string> the HTML of each field's merge view
     */
    private function mergeSections(string $body): array
    {
        $sections = [];
        foreach (array_slice(explode('data-workspacesguard-merge="', $body), 1) as $section) {
            $sections[strstr($section, '"', true)] = $section;
        }
        return $sections;
    }

    private function enterBackend(int $userUid, int $workspace): BackendUserAuthentication
    {
        $user = $this->setUpBackendUser($userUid);
        $user->setWorkspace($workspace);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);
        return $user;
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $body
     */
    private function dispatch(array $query, ?array $body = null): ResponseInterface
    {
        $request = (new ServerRequest('https://localhost/typo3/workspaces-guard/resolve', $body === null ? 'GET' : 'POST'))
            ->withQueryParams($query)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', $this->get(Router::class)->getRoute('workspacesguard_resolve'));
        if ($body !== null) {
            $request = $request->withParsedBody($body);
        }
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $response = $this->get(ResolveController::class)->handleRequest($request);
        self::assertSame(200, $response->getStatusCode(), 'dialog responds with 200');
        return $response;
    }

    private function process(BackendUserAuthentication $user, array $data): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, [], $user);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog, 'DataHandler errors');
    }
}
