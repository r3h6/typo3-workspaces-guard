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
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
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
        $this->process($admin, ['tt_content' => [10 => ['header' => 'Live header', 'subheader' => 'Live sub', 'header_layout' => '2', 'bodytext' => 'New text', 'categories' => '2,1']]]);
        $admin->setWorkspace(1);
        $version = (int)BackendUtility::getWorkspaceVersionOfRecord(1, 'tt_content', 10, 'uid')['uid'];

        $body = (string)$this->dispatch(['table' => 'tt_content', 'uid' => $version])->getBody();
        self::assertStringNotContainsString('class="module-docheader', $body, 'dialog in the modal has no empty module docheader');
        foreach (['Intro', 'Live header', 'WS header', 'name="decisions[header]"', 'name="decisions[subheader]"'] as $expected) {
            self::assertStringContainsString($expected, $body, 'dialog for tt_content:' . $version . ' shows ' . $expected);
        }
        foreach (['name="chunks[header][0]"', 'id="decision-header-merge" data-merge-result-choice disabled', 'name="merge[header]" value="" data-merge-output'] as $expected) {
            self::assertStringContainsString($expected, $body, 'text field header is merged with a conflict chunk to decide: ' . $expected);
        }
        foreach (['id="decision-bodytext-merge" data-merge-result-choice>', 'name="merge[bodytext]" value="New text 2" data-merge-output'] as $expected) {
            self::assertStringContainsString($expected, $body, 'text field bodytext without conflict chunks has its merge result without JavaScript: ' . $expected);
        }
        $sections = $this->fieldSections($body);
        foreach (['header', 'bodytext', 'categories', 'header_layout', 'subheader'] as $field) {
            foreach (['workspace', 'result', 'live'] as $column) {
                self::assertStringContainsString('data-preview="' . $column . '"', $sections[$field] ?? '', $field . ' is shown in the field frame with the ' . $column . ' column');
            }
        }
        foreach (['bodytext' => true, 'categories' => true, 'header' => true, 'header_layout' => false] as $field => $hasSwitch) {
            self::assertSame($hasSwitch, str_contains($sections[$field], 'data-merge-mode="source"'), $field . ($hasSwitch ? ' has' : ' has no') . ' switch to the merge view');
            self::assertSame($hasSwitch, str_contains($sections[$field], 'data-merge-source'), $field . ($hasSwitch ? ' has' : ' has no') . ' source merge grid');
        }
        self::assertStringNotContainsString('workspacesguard-inline-choice', $sections['header'], 'input field header decides its conflict chunk in the merge view, not in the result line');
        self::assertSame(
            '<mark class="workspacesguard-live">Category two</mark>, Category one',
            $this->column($sections['categories'], 'live'),
            'categories live column shows the category titles, the live addition marked, no uids'
        );
        self::assertSame('Category one', $this->column($sections['categories'], 'workspace'), 'categories workspace column shows the category title');
        foreach ($sections as $field => $section) {
            self::assertStringNotContainsString('data-original', $section, $field . ' shows no original line, its marks show the changes');
            self::assertStringNotContainsString('data-merge-hint', $section, $field . ' does not repeat the merge hint');
        }
        self::assertSame(1, substr_count($body, 'data-merge-hint'), 'dialog with merged fields shows the merge hint once');
        foreach (['id="decision-categories-merge" data-merge-result-choice>', 'name="merge[categories]" value="2,1" data-merge-output'] as $expected) {
            self::assertStringContainsString($expected, $sections['categories'], 'category added on live only is pre-filled without conflict: ' . $expected);
        }
        foreach ($sections as $field => $section) {
            foreach (['name="manual[', '-manual"'] as $unexpected) {
                self::assertStringNotContainsString($unexpected, $section, $field . ' offers no whole-value editing: ' . $unexpected);
            }
        }
        self::assertSame(1, substr_count($body, '/record/edit'), 'dialog links once to the record form');
        self::assertStringNotContainsString('target="_top"', $body, 'link to the record form does not replace the whole backend');
        self::assertStringContainsString('data-workspacesguard-edit-record', $body, 'link to the record form is opened in the content area by the dialog module');
        self::assertStringNotContainsString('data-workspacesguard-resolved', $body, 'dialog shown without a POST marks no saved decision');
        self::assertSame('<mark class="workspacesguard-ws">Layout 1</mark>', $this->column($sections['header_layout'], 'workspace'), 'select field header_layout shows its item label');
        self::assertStringContainsString('data-not-decided', $this->column($sections['header_layout'], 'result'), 'select field header_layout without decision is not decided');
        preg_match_all('/name="liveFingerprint\[(\w+)\]" value="(\w+)"/', $body, $matches);
        $liveFingerprints = array_combine($matches[1], $matches[2]);
        ksort($liveFingerprints);
        self::assertSame(['bodytext', 'categories', 'header', 'header_layout', 'subheader'], array_keys($liveFingerprints), 'dialog posts the live value it shows of every field');

        // Plain text field: multi-line text with the switch to its merge view
        $richTextConfig = $GLOBALS['TCA']['tt_content']['types']['textpic']['columnsOverrides']['bodytext']['config']['enableRichtext'] ?? null;
        $GLOBALS['TCA']['tt_content']['types']['textpic']['columnsOverrides']['bodytext']['config']['enableRichtext'] = false;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $bodytext = $this->fieldSections((string)$this->dispatch(['table' => 'tt_content', 'uid' => $version])->getBody())['bodytext'];
        self::assertStringContainsString('data-merge-mode="source"', $bodytext, 'plain text field bodytext has the switch to the merge view');
        self::assertStringNotContainsString('<iframe', $bodytext, 'plain text field bodytext is shown as text, not rendered');
        $GLOBALS['TCA']['tt_content']['types']['textpic']['columnsOverrides']['bodytext']['config']['enableRichtext'] = $richTextConfig;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        $this->process($admin, ['tt_content' => [11 => ['bodytext' => '<p>Other <strong>words</strong></p>']]]);
        $admin->setWorkspace(0);
        $this->process($admin, ['tt_content' => [11 => ['bodytext' => '<p>Other text <img src="x" onerror="alert(1)"><script>alert(2)</script></p>']]]);
        $admin->setWorkspace(1);
        $richTextVersion = (int)BackendUtility::getWorkspaceVersionOfRecord(1, 'tt_content', 11, 'uid')['uid'];
        $section = $this->fieldSections((string)$this->dispatch(['table' => 'tt_content', 'uid' => $richTextVersion])->getBody())['bodytext'];
        self::assertSame(3, substr_count($section, '<iframe class="workspacesguard-preview" sandbox=""'), 'rich-text field bodytext of CType text renders three frames with an empty sandbox');
        preg_match_all('/srcdoc="([^"]*)"/', $section, $matches);
        $frames = array_map(html_entity_decode(...), $matches[1]);
        self::assertCount(3, $frames, 'rich-text field bodytext: workspace, result and live frame have a document');
        foreach (['onerror', '<script'] as $unsafe) {
            self::assertStringNotContainsString($unsafe, implode('', $frames), 'sanitized frames of bodytext contain no ' . $unsafe);
        }
        foreach (['<p>', '<strong>', '<mark class="workspacesguard-ws">', 'merge-preview.css'] as $kept) {
            self::assertStringContainsString($kept, $frames[0], 'workspace frame of bodytext keeps ' . $kept);
        }
        self::assertStringContainsString('workspacesguard-placeholder', $frames[1], 'result frame of bodytext shows the undecided conflict as a placeholder');

        $body = (string)$this->dispatch(['table' => 'tt_content', 'uid' => 10])->getBody();
        self::assertStringContainsString('name="decisions[header]"', $body, 'dialog opened with the live uid shows the version of the current workspace');

        $body = (string)$this->dispatch(['table' => 'tt_content', 'uid' => $version, 'field' => 'header'])->getBody();
        self::assertStringContainsString('name="decisions[header]"', $body, 'single field dialog shows header');
        self::assertStringNotContainsString('name="decisions[subheader]"', $body, 'single field dialog hides subheader');
        self::assertStringNotContainsString('/record/edit', $body, 'single field dialog opened from the record form does not link to the record form');

        $body = (string)$this->dispatch(['table' => 'tt_content', 'uid' => $version], [
            'decisions' => ['header' => 'merge', 'subheader' => 'workspace', 'header_layout' => 'live', 'bodytext' => 'merge', 'categories' => 'merge'],
            'merge' => ['header' => 'WS header Live header', 'bodytext' => 'New text 2', 'categories' => '2,1'],
            'liveFingerprint' => ['header' => str_repeat('0', 64)] + $liveFingerprints,
        ])->getBody();
        self::assertNotSame([], $this->get(VersionStateRepository::class)->find('tt_content', $version)->conflicts, 'decisions on an outdated live value resolve nothing');
        self::assertStringNotContainsString('data-workspacesguard-resolved', $body, 'decisions rejected because live changed mark no saved decision');

        $conflictsBefore = $this->get(VersionStateRepository::class)->find('tt_content', $version)->conflicts;
        $this->dispatch(['table' => 'tt_content', 'uid' => $version], [
            'decisions' => ['header' => 'manual'],
            'liveFingerprint' => $liveFingerprints,
            'manual' => ['header' => 'Manual header'],
        ]);
        self::assertSame($conflictsBefore, $this->get(VersionStateRepository::class)->find('tt_content', $version)->conflicts, 'posted decision manual is no choice and resolves nothing');
        self::assertNotSame('Manual header', BackendUtility::getRecord('tt_content', $version, 'header', '', false)['header'], 'posted manual value is not written');

        $body = (string)$this->dispatch(['table' => 'tt_content', 'uid' => $version], [
            'decisions' => ['header' => 'merge', 'subheader' => 'workspace', 'header_layout' => 'live', 'bodytext' => 'merge', 'categories' => 'merge'],
            'liveFingerprint' => $liveFingerprints,
            'merge' => ['header' => 'WS header Live header', 'bodytext' => 'New text 2', 'categories' => '1,2'],
            'chunks' => ['header' => ['both']],
        ])->getBody();
        self::assertSame([], $this->get(VersionStateRepository::class)->find('tt_content', $version)->conflicts, 'posted decisions resolve the conflicts');
        self::assertStringContainsString('data-workspacesguard-resolved', $body, 'dialog after saved decisions marks the saved decision for the opener');
        $row = BackendUtility::getRecord('tt_content', $version, 'header,header_layout', '', false);
        self::assertSame('WS header Live header', $row['header'], 'posted merge result writes the merged value');
        self::assertSame(2, (int)$row['header_layout'], 'posted take live writes the live value');
        $categories = $this->get(ConnectionPool::class)->getConnectionForTable('sys_category_record_mm')->select(['uid_local'], 'sys_category_record_mm', ['uid_foreign' => $version, 'tablenames' => 'tt_content', 'fieldname' => 'categories'], [], ['sorting_foreign' => 'ASC'])->fetchFirstColumn();
        self::assertSame([1, 2], array_map(intval(...), $categories), 'posted merge result of list field categories writes its order');

        $admin->setWorkspace(0);
        $this->process($admin, ['tt_content' => [10 => ['subheader' => 'Livesub2']]]);
        $connectionPool = $this->get(ConnectionPool::class);
        $fieldAccess = 'tt_content:categories,tt_content:image,tt_content:subheader';
        $connectionPool->getConnectionForTable('be_groups')->update('be_groups', ['non_exclude_fields' => $fieldAccess], ['uid' => 1]);
        $this->enterBackend(2, 2);
        $body = (string)$this->dispatch(['table' => 'tt_content', 'uid' => $version])->getBody();
        self::assertStringContainsString('Workspace one', $body, 'read-only dialog names the workspace to switch to');
        self::assertStringNotContainsString('name="decisions[', $body, 'read-only dialog for an editor in workspace 2 has no decisions');
        self::assertStringNotContainsString('/record/edit', $body, 'read-only dialog does not link to the record form');
        self::assertStringContainsString('Livesub2', $body, 'read-only dialog shows the values to an editor who may read the version');

        $denials = [
            'editor without access to the exclude field subheader' => ['be_groups', ['non_exclude_fields' => 'tt_content:categories,tt_content:image'], ['non_exclude_fields' => $fieldAccess], 1],
            'editor without access to the default language' => ['be_groups', ['allowed_languages' => '1'], ['allowed_languages' => ''], 1],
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
     * @return array<string, string> the HTML of each field's section
     */
    private function fieldSections(string $body): array
    {
        $sections = [];
        foreach (array_slice(explode('data-workspacesguard-field="', $body), 1) as $section) {
            $sections[strstr($section, '"', true)] = $section;
        }
        return $sections;
    }

    /**
     * The HTML of a preview column of a field section.
     */
    private function column(string $section, string $column): string
    {
        preg_match('#data-preview="' . $column . '">(.*?)</div>#s', $section, $matches);
        return trim($matches[1] ?? '');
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
