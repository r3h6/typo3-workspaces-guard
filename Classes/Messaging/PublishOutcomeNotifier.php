<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Messaging;

use R3H6\WorkspacesGuard\Domain\Model\BlockedPublication;
use R3H6\WorkspacesGuard\Domain\Model\OverriddenPublication;
use R3H6\WorkspacesGuard\Domain\Model\Publication;
use R3H6\WorkspacesGuard\Domain\Model\PublishOutcome;
use R3H6\WorkspacesGuard\Domain\Model\PublishReport;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\SysLog\Action\Database as DatabaseAction;
use TYPO3\CMS\Core\SysLog\Error as SystemLogErrorClassification;
use TYPO3\CMS\Core\SysLog\Type as SystemLogType;

/**
 * Records what the guard did to a publish: a log entry per blocked or
 * overridden record, and a publish outcome in the session of the publishing
 * user, which the workspaces module shows as a summary.
 */
final readonly class PublishOutcomeNotifier
{
    public const SESSION_KEY = 'workspaces_guard.publishOutcomes';
    private const MAX_OUTCOMES = 100;

    public function __construct(
        private LanguageServiceFactory $languageServiceFactory,
        private TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    public function notify(PublishReport $report, DataHandler $dataHandler): void
    {
        $languageService = $this->languageServiceFactory->createFromUserPreferences($dataHandler->BE_USER);
        $outcomes = [];
        foreach ($report->blocked as $blocked) {
            $outcomes[] = $this->blocked($blocked, $dataHandler->BE_USER, $languageService);
        }
        foreach ($report->overridden as $overridden) {
            $outcomes[] = $this->overridden($overridden, $dataHandler->BE_USER, $languageService);
        }
        if ($outcomes !== []) {
            $this->remember($dataHandler->BE_USER, $outcomes);
        }
    }

    private function blocked(BlockedPublication $blocked, BackendUserAuthentication $user, LanguageService $languageService): PublishOutcome
    {
        $publication = $blocked->publication;
        $fields = $blocked->state?->conflicts ?? [];
        $unverifiable = $blocked->state?->unverifiable ?? false;
        $outcome = new PublishOutcome(
            PublishOutcome::BLOCKED,
            $publication->key(),
            $this->recordTitle($publication),
            $this->workspaceTitle($publication),
            $this->fieldLabels($languageService, $publication->table, $fields),
            $unverifiable,
            $blocked->blockedBy !== null ? $this->recordTitle($blocked->blockedBy) : '',
        );
        $this->log($user, $publication, SystemLogErrorClassification::USER_ERROR, match (true) {
            $blocked->blockedBy !== null => 'Record {table}:{uid} was not published from workspace "{workspace}": it is published together with the blocked record {blockedBy}',
            $unverifiable => 'Record {table}:{uid} was not published from workspace "{workspace}": its changes cannot be determined',
            default => 'Record {table}:{uid} was not published from workspace "{workspace}": live changed the same fields ({fields})',
        }, $outcome->workspace, $fields, $unverifiable, ['blockedBy' => $blocked->blockedBy?->key() ?? '']);
        return $outcome;
    }

    private function overridden(OverriddenPublication $overridden, BackendUserAuthentication $user, LanguageService $languageService): PublishOutcome
    {
        $publication = $overridden->publication;
        $state = $overridden->state;
        $outcome = new PublishOutcome(
            PublishOutcome::OVERRIDDEN,
            $publication->key(),
            $this->recordTitle($publication),
            $this->workspaceTitle($publication),
            $this->fieldLabels($languageService, $publication->table, $state->conflicts),
            $state->unverifiable,
            '',
        );
        $this->log(
            $user,
            $publication,
            SystemLogErrorClassification::WARNING,
            $state->unverifiable
                ? 'Record {table}:{uid} was published from workspace "{workspace}" although its changes cannot be determined'
                : 'Record {table}:{uid} was published from workspace "{workspace}" over live changes of the same fields ({fields})',
            $outcome->workspace,
            $state->conflicts,
            $state->unverifiable,
        );
        return $outcome;
    }

    /**
     * Logs through the backend user, not DataHandler::log(): that would add
     * the entry to the DataHandler errorLog, which makes the mass publish of
     * the workspaces module stop after the first batch.
     *
     * @param list<string> $fields
     * @param array<string, string> $data
     */
    private function log(BackendUserAuthentication $user, Publication $publication, int $error, string $details, string $workspace, array $fields, bool $unverifiable, array $data = []): void
    {
        $pid = (int)(BackendUtility::getRecord($publication->table, $publication->liveUid, 'pid', '', false)['pid'] ?? 0);
        $user->writelog(
            SystemLogType::DB,
            DatabaseAction::PUBLISH,
            $error,
            null,
            $details,
            [
                'table' => $publication->table,
                'uid' => $publication->liveUid,
                'workspace' => $workspace,
                'fields' => implode(',', $fields),
                'unverifiable' => $unverifiable,
                ...$data,
            ],
            $publication->table,
            $publication->liveUid,
            null,
            $pid
        );
    }

    /**
     * Appends the outcomes to the session, keeping the newest. A user without
     * a session, such as the CLI user of auto-publish, gets the log entries
     * only.
     *
     * @param non-empty-list<PublishOutcome> $outcomes
     */
    private function remember(BackendUserAuthentication $user, array $outcomes): void
    {
        if (!$this->hasSession($user)) {
            return;
        }
        $stored = $user->getSessionData(self::SESSION_KEY) ?: [];
        foreach ($outcomes as $outcome) {
            $stored[] = $outcome->toArray();
        }
        $user->setAndSaveSessionData(self::SESSION_KEY, array_slice($stored, -self::MAX_OUTCOMES));
    }

    /**
     * The user API offers no check; getSession() fails on a user without one.
     */
    private function hasSession(BackendUserAuthentication $user): bool
    {
        try {
            $user->getSession();
            return true;
        } catch (\TypeError) {
            return false;
        }
    }

    private function recordTitle(Publication $publication): string
    {
        $liveRecord = BackendUtility::getRecord($publication->table, $publication->liveUid, '*', '', false) ?? [];
        return BackendUtility::getRecordTitle($publication->table, $liveRecord);
    }

    private function workspaceTitle(Publication $publication): string
    {
        $workspace = (int)(BackendUtility::getRecord($publication->table, $publication->versionUid, 't3ver_wsid', '', false)['t3ver_wsid'] ?? 0);
        return (string)(BackendUtility::getRecord('sys_workspace', $workspace, 'title')['title'] ?? $workspace);
    }

    /**
     * @param list<string> $fields
     * @return list<string>
     */
    private function fieldLabels(LanguageService $languageService, string $table, array $fields): array
    {
        $schema = $this->tcaSchemaFactory->get($table);
        return array_map(
            static fn(string $field): string => $schema->hasField($field) ? ($languageService->sL($schema->getField($field)->getLabel()) ?: $field) : $field,
            $fields
        );
    }
}
