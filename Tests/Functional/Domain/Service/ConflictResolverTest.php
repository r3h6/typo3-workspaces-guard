<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional\Domain\Service;

use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Model\AccessProblem;
use R3H6\WorkspacesGuard\Domain\Model\FieldDecision;
use R3H6\WorkspacesGuard\Domain\Model\FieldKind;
use R3H6\WorkspacesGuard\Domain\Model\MergeChunk;
use R3H6\WorkspacesGuard\Domain\Model\Resolution;
use R3H6\WorkspacesGuard\Domain\Model\VersionState;
use R3H6\WorkspacesGuard\Domain\Repository\RecordValues;
use R3H6\WorkspacesGuard\Domain\Repository\VersionStateRepository;
use R3H6\WorkspacesGuard\Domain\Service\AccessDeniedException;
use R3H6\WorkspacesGuard\Domain\Service\ComparableFieldsFactory;
use R3H6\WorkspacesGuard\Domain\Service\ConflictResolver;
use R3H6\WorkspacesGuard\Domain\Service\LiveChangedException;
use R3H6\WorkspacesGuard\Domain\Service\VersionStateService;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Workspaces\Service\StagesService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ConflictResolverTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['r3h6/workspaces-guard'];

    private BackendUserAuthentication $user;

    #[Test]
    public function resolvesConflictsFieldByField(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Scenario.csv');
        $this->user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->user);
        $resolver = $this->get(ConflictResolver::class);

        $this->user->setWorkspace(1);
        $this->process(['tt_content' => [10 => ['header' => 'WS header', 'subheader' => 'WS sub', 'bodytext' => 'WS text', 'header_link' => 'ws-link']]]);
        $version = $this->versionUid(1, 10);
        $this->inLive(['tt_content' => [10 => ['header' => 'Live header', 'subheader' => 'Live sub', 'bodytext' => 'Live text 2', 'header_link' => 'live-link']]]);
        $conflicts = $this->state($version)->conflicts;
        sort($conflicts);
        self::assertSame(['bodytext', 'header', 'header_link', 'subheader'], $conflicts, 'four conflicts before resolving');
        // Legacy Latin-1 bytes, which DataHandler would not store as they are
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tt_content');
        $connection->update('tt_content', ['subheader' => "WS Gr\xfc\xdfe"], ['uid' => $version]);
        $connection->update('tt_content', ['subheader' => "Live Gr\xfc\xdfe"], ['uid' => 10]);
        $merges = [];
        $kinds = [];
        foreach ($resolver->resolvableFields('tt_content', $version) as $field) {
            $merges[$field->field] = $field->merge;
            $kinds[$field->field] = $field->kind;
        }
        self::assertSame(FieldKind::SingleLineText, $kinds['header'], 'input field header of CType textpic is single-line text');
        self::assertSame(FieldKind::RichText, $kinds['bodytext'], 'bodytext of CType textpic is rich text through columnsOverrides');
        self::assertSame(FieldKind::Value, $kinds['header_link'], 'link field header_link is a value');
        self::assertSame('WS text 2', implode('', array_map(static fn(MergeChunk $chunk): ?string => $chunk->result, $merges['bodytext']->chunks ?? [])), 'text field bodytext: merge takes the workspace and the live change');
        self::assertTrue($merges['header']?->hasConflicts(), 'input field header: merge has a conflict chunk');
        self::assertNull($merges['header_link'], 'link field header_link: no merge');
        self::assertNull($merges['subheader'], 'input field subheader with Latin-1 bytes, not valid UTF-8: no merge');
        $connection->update('tt_content', ['subheader' => 'WS sub'], ['uid' => $version]);
        $connection->update('tt_content', ['subheader' => 'Live sub'], ['uid' => 10]);

        // Take live and keep workspace together: content changes, review restarts
        $this->setStage($version, StagesService::STAGE_PUBLISH_ID);
        $resolver->resolve('tt_content', $version, [
            new FieldDecision('header', Resolution::TakeLive),
            new FieldDecision('subheader', Resolution::KeepWorkspace),
        ], $this->user);
        $row = $this->row($version);
        self::assertSame('Live header', $row['header'], 'take live: version has the live value');
        self::assertSame('WS sub', $row['subheader'], 'keep workspace: version keeps its value');
        self::assertSame(0, (int)$row['t3ver_stage'], 'stage after resolving content: editing');
        self::assertNotContains('header', $this->state($version)->conflicts, 'take live: no conflict');
        self::assertNotContains('subheader', $this->state($version)->conflicts, 'keep workspace: no conflict');

        // Live changes while the user decides: the decision is rejected
        $seenLive = [];
        foreach ($resolver->resolvableFields('tt_content', $version) as $field) {
            $seenLive[$field->field] = $field->liveFingerprint;
        }
        $this->inLive(['tt_content' => [10 => ['bodytext' => 'Live text 2 edited']]]);
        $stateBefore = $this->state($version);
        try {
            $resolver->resolve('tt_content', $version, [new FieldDecision('bodytext', Resolution::Merge, 'WS text 2', $seenLive['bodytext'])], $this->user);
            self::fail('live bodytext changed after the dialog showed it: deciding it is rejected');
        } catch (LiveChangedException) {
        }
        self::assertSame('WS text', $this->row($version)['bodytext'], 'live changed while deciding: version bodytext unchanged');
        self::assertEquals($stateBefore, $this->state($version), 'live changed while deciding: bodytext stays a conflict');
        $this->inLive(['tt_content' => [10 => ['bodytext' => 'Live text 2']]]);

        // Keep workspace only, live back at the value seen: stage kept
        $this->setStage($version, StagesService::STAGE_PUBLISH_ID);
        $resolver->resolve('tt_content', $version, [new FieldDecision('bodytext', Resolution::KeepWorkspace, null, $seenLive['bodytext'])], $this->user);
        self::assertSame(StagesService::STAGE_PUBLISH_ID, (int)$this->row($version)['t3ver_stage'], 'stage kept after keep workspace only');
        self::assertNotContains('bodytext', $this->state($version)->conflicts, 'keep workspace only: no conflict');

        // Merged value
        $resolver->resolve('tt_content', $version, [new FieldDecision('header_link', Resolution::Merge, 'merged-link')], $this->user);
        self::assertSame('merged-link', $this->row($version)['header_link'], 'merge result: version has the merged value');
        self::assertSame([], $this->state($version)->conflicts, 'all conflicts resolved');

        // Live changes again after resolving
        $this->inLive(['tt_content' => [10 => ['subheader' => 'Live sub 2']]]);
        self::assertSame(['subheader'], $this->state($version)->conflicts, 'keep workspace: conflict again after live changes the field again');

        // Relation field the workspace did not change: live changes are merged on the workspace value as original
        $this->inLive(['tt_content' => [10 => ['categories' => '2,1']]]);
        $relationFields = [];
        foreach ($resolver->resolvableFields('tt_content', $version) as $field) {
            $relationFields[$field->field] = $field;
        }
        self::assertSame(FieldKind::List, $relationFields['categories']->kind, 'category field categories is a list');
        self::assertTrue($relationFields['categories']->originalKnown, 'categories untouched in the workspace: original known');
        self::assertSame('1', $relationFields['categories']->original, 'categories untouched in the workspace: workspace value is the original');
        self::assertFalse($relationFields['categories']->merge->hasConflicts(), 'category added on live only: no conflict');
        self::assertSame('2,1', $relationFields['categories']->merge->text, 'category added on live only: merge result is the live list');
        $resolver->resolve('tt_content', $version, [new FieldDecision('categories', Resolution::Merge, $relationFields['categories']->merge->text)], $this->user);
        $comparableFields = $this->get(ComparableFieldsFactory::class)->forTable('tt_content');
        self::assertSame('2,1', $this->get(RecordValues::class)->of('tt_content', $version, $comparableFields)['categories'], 'use merge result: version has the merged categories');
        self::assertNotContains('categories', $this->state($version)->conflicts, 'use merge result: categories not in conflict');

        // Unverifiable version: deciding all differing fields
        $this->process(['tt_content' => [11 => ['header' => 'WS second', 'bodytext' => 'WS other text']]]);
        $unverifiable = $this->versionUid(1, 11);
        $this->inLive(['tt_content' => [11 => ['categories' => '2']]]);
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_history')->delete('sys_history', ['recuid' => $unverifiable, 'tablename' => 'tt_content']);
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->update('tt_content', [VersionStateRepository::COLUMN => null], ['uid' => $unverifiable]);
        $this->get(VersionStateService::class)->recompute('tt_content', $unverifiable);
        self::assertTrue($this->state($unverifiable)->unverifiable, 'tt_content:11 version without history is unverifiable');
        // A file reference new in the workspace
        $references = $this->get(ConnectionPool::class)->getConnectionForTable('sys_file_reference');
        $references->insert('sys_file_reference', [
            'pid' => 1, 'uid_local' => 1, 'uid_foreign' => 11, 'tablenames' => 'tt_content', 'fieldname' => 'image', 't3ver_wsid' => 1, 't3ver_state' => 1,
        ]);
        $newReference = (int)$references->lastInsertId();
        $fieldsToResolve = $resolver->fieldsToResolve('tt_content', $unverifiable);
        sort($fieldsToResolve);
        self::assertSame(['bodytext', 'categories', 'header', 'image'], $fieldsToResolve, 'unverifiable: every field that differs from live is listed');
        $unverifiableFields = [];
        foreach ($resolver->resolvableFields('tt_content', $unverifiable) as $field) {
            $unverifiableFields[$field->field] = $field;
        }
        self::assertSame(FieldKind::RichText, $unverifiableFields['bodytext']->kind, 'CType text: bodytext is rich text through columnsOverrides');
        self::assertSame(FieldKind::SingleLineText, $unverifiableFields['header']->kind, 'CType text: header is single-line text');
        self::assertFalse($unverifiableFields['categories']->originalKnown, 'unverifiable: categories original unknown');
        self::assertTrue($unverifiableFields['categories']->merge->hasConflicts(), 'unverifiable: category only in live is a conflict');
        self::assertSame(FieldKind::Child, $unverifiableFields['image']->kind, 'file field image holds child records');
        $references->delete('sys_file_reference', ['uid' => $newReference]);
        try {
            $resolver->resolve('tt_content', $unverifiable, [new FieldDecision('header', Resolution::KeepWorkspace)], $this->user);
            self::fail('unverifiable: deciding only some differing fields is rejected');
        } catch (\InvalidArgumentException) {
        }
        $resolver->resolve('tt_content', $unverifiable, [
            new FieldDecision('header', Resolution::KeepWorkspace),
            new FieldDecision('bodytext', Resolution::TakeLive),
            new FieldDecision('categories', Resolution::TakeLive),
        ], $this->user);
        $state = $this->state($unverifiable);
        self::assertFalse($state->unverifiable, 'deciding all differing fields: not unverifiable');
        self::assertSame(['header' => 'Second'], $state->changed, 'deciding all differing fields: kept field is a workspace change');
        self::assertSame('Other text', $this->row($unverifiable)['bodytext'], 'deciding all differing fields: taken field equals live');

        // Take live keeps NULL distinct from the empty string
        $this->inLive(['sys_file_reference' => [1 => ['description' => 'Old description']]]);
        $this->process(['sys_file_reference' => [1 => ['description' => 'WS description']]]);
        $reference = (int)BackendUtility::getWorkspaceVersionOfRecord(1, 'sys_file_reference', 1, 'uid')['uid'];
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_file_reference')->update('sys_file_reference', ['description' => null], ['uid' => 1]);
        $resolver->resolve('sys_file_reference', $reference, [new FieldDecision('description', Resolution::TakeLive)], $this->user);
        self::assertNull(BackendUtility::getRecord('sys_file_reference', $reference, 'description', '', false)['description'], 'take live NULL: version has NULL, not the empty string');
        self::assertArrayNotHasKey('description', $this->get(VersionStateRepository::class)->find('sys_file_reference', $reference)->changed, 'take live NULL: field is no workspace change');

        // Single-value relation: changed on both sides is a value to choose, not a list to merge
        $this->process(['pages' => [2 => ['shortcut' => 1]]]);
        $this->inLive(['pages' => [2 => ['shortcut' => 2]]]);
        $pageVersion = (int)BackendUtility::getWorkspaceVersionOfRecord(1, 'pages', 2, 'uid')['uid'];
        $pageFields = [];
        foreach ($resolver->resolvableFields('pages', $pageVersion) as $field) {
            $pageFields[$field->field] = $field;
        }
        self::assertSame(FieldKind::Value, $pageFields['shortcut']->kind, 'group field pages.shortcut with relationship manyToOne is a single value');
        self::assertNull($pageFields['shortcut']->merge, 'single-value relation pages.shortcut is not merged item by item');

        // Access: only in the version's workspace with edit access to the record
        $editor = $this->setUpBackendUser(2);
        $editor->setWorkspace(1);
        self::assertNull($resolver->accessProblem('tt_content', $version, $editor), 'editor in workspace 1 may resolve tt_content:10');
        $this->assertResolveDenied($resolver, $version, $editor, 'editor without access to the exclude field tt_content.subheader');
        $resolver->resolve('tt_content', $version, [new FieldDecision('header', Resolution::KeepWorkspace)], $editor);
        $editor->setWorkspace(2);
        self::assertSame(AccessProblem::OtherWorkspace, $resolver->accessProblem('tt_content', $version, $editor), 'editor in workspace 2 must switch to workspace 1');
        $this->assertResolveDenied($resolver, $version, $editor, 'editor in workspace 2');

        $this->process(['tt_content' => [13 => ['subheader' => 'WS sub 13']]]);
        $hiddenFieldVersion = $this->versionUid(1, 13);
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_history')->delete('sys_history', ['recuid' => $hiddenFieldVersion, 'tablename' => 'tt_content']);
        $connection->update('tt_content', [VersionStateRepository::COLUMN => null], ['uid' => $hiddenFieldVersion]);
        $this->get(VersionStateService::class)->recompute('tt_content', $hiddenFieldVersion);
        $editor->setWorkspace(1);
        self::assertSame(AccessProblem::NoFieldAccess, $resolver->accessProblem('tt_content', $hiddenFieldVersion, $editor), 'editor cannot resolve unverifiable tt_content:13 that differs in the exclude field subheader');

        $this->get(ConnectionPool::class)->getConnectionForTable('sys_category')->insert('sys_category', ['uid' => 3, 'pid' => 0, 'title' => 'Root category']);
        $this->process(['sys_category' => [3 => ['title' => 'WS root category']]]);
        $this->inLive(['sys_category' => [3 => ['title' => 'Live root category']]]);
        $this->get(ConnectionPool::class)->getConnectionForTable('be_groups')->update('be_groups', ['tables_modify' => 'pages,tt_content,sys_file_reference,sys_category'], ['uid' => 1]);
        $editor = $this->setUpBackendUser(2);
        $editor->setWorkspace(1);
        $categoryVersion = (int)BackendUtility::getWorkspaceVersionOfRecord(1, 'sys_category', 3, 'uid')['uid'];
        self::assertNull($resolver->accessProblem('sys_category', $categoryVersion, $editor), 'editor may resolve sys_category:3 on the root level, as sys_category ignores the root level restriction');

        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['perms_group' => 1], ['uid' => 1]);
        $editor->setWorkspace(1);
        self::assertSame(AccessProblem::NoEditAccess, $resolver->accessProblem('tt_content', $version, $editor), 'editor without content edit permission on page 1');
        $this->assertResolveDenied($resolver, $version, $editor, 'editor without content edit permission on page 1');

        // A CType without type falls back to the default type, as in FormEngine
        $this->inLive(['tt_content' => [10 => ['bodytext' => 'Live text 3']]]);
        $GLOBALS['TCA']['tt_content']['types']['1'] = [
            'showitem' => 'header, bodytext',
            'columnsOverrides' => ['bodytext' => ['config' => ['enableRichtext' => true]]],
        ];
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        foreach (['empty' => '', 'unregistered' => 'unregistered'] as $case => $cType) {
            $connection->update('tt_content', ['CType' => $cType], ['uid' => $version]);
            $kinds = [];
            foreach ($resolver->resolvableFields('tt_content', $version) as $field) {
                $kinds[$field->field] = $field->kind;
            }
            self::assertSame(FieldKind::RichText, $kinds['bodytext'] ?? null, $case . ' CType: bodytext is rich text through columnsOverrides of default type 1');
        }
    }

    private function assertResolveDenied(ConflictResolver $resolver, int $version, BackendUserAuthentication $user, string $case): void
    {
        $stateBefore = $this->state($version);
        try {
            $resolver->resolve('tt_content', $version, [new FieldDecision('subheader', Resolution::KeepWorkspace)], $user);
            self::fail($case . ': resolving is denied');
        } catch (AccessDeniedException) {
        }
        self::assertEquals($stateBefore, $this->state($version), $case . ': state of tt_content:' . $version . ' is unchanged');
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

    private function setStage(int $uid, int $stage): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->update('tt_content', ['t3ver_stage' => $stage], ['uid' => $uid]);
    }

    private function versionUid(int $workspace, int $liveUid): int
    {
        return (int)BackendUtility::getWorkspaceVersionOfRecord($workspace, 'tt_content', $liveUid, 'uid')['uid'];
    }

    private function state(int $uid): ?VersionState
    {
        return $this->get(VersionStateRepository::class)->find('tt_content', $uid);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $uid): array
    {
        return $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->executeQuery('SELECT * FROM tt_content WHERE uid = ?', [$uid])->fetchAssociative() ?: [];
    }
}
