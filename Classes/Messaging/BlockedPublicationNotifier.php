<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Messaging;

use R3H6\WorkspacesGuard\Domain\Model\BlockedPublication;
use R3H6\WorkspacesGuard\Domain\Model\Publication;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageQueue;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\SysLog\Action\Database as DatabaseAction;
use TYPO3\CMS\Core\SysLog\Error as SystemLogErrorClassification;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * Tells why a record was not published: a DataHandler log entry, and a
 * notification the backend shows on the next rendered module (the workspace
 * module ignores DataHandler errors of its AJAX publish actions).
 */
final readonly class BlockedPublicationNotifier
{
    private const LABELS = 'LLL:EXT:workspaces_guard/Resources/Private/Language/locallang.xlf:';

    public function __construct(
        private FlashMessageService $flashMessageService,
        private LanguageServiceFactory $languageServiceFactory,
        private TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    public function notify(BlockedPublication $blocked, DataHandler $dataHandler): void
    {
        $publication = $blocked->publication;
        $languageService = $this->languageServiceFactory->createFromUserPreferences($dataHandler->BE_USER);
        $liveRecord = BackendUtility::getRecord($publication->table, $publication->liveUid, '*', '', false) ?? [];
        $workspaceUid = (int)(BackendUtility::getRecord($publication->table, $publication->versionUid, 't3ver_wsid', '', false)['t3ver_wsid'] ?? 0);
        $workspace = (string)(BackendUtility::getRecord('sys_workspace', $workspaceUid, 'title')['title'] ?? $workspaceUid);
        $fields = $blocked->state?->conflicts ?? [];

        $dataHandler->log(
            $publication->table,
            $publication->liveUid,
            DatabaseAction::PUBLISH,
            null,
            SystemLogErrorClassification::USER_ERROR,
            $this->logDetails($blocked),
            null,
            [
                'table' => $publication->table,
                'uid' => $publication->liveUid,
                'workspace' => $workspace,
                'fields' => implode(',', $fields),
                'unverifiable' => $blocked->state?->unverifiable ?? false,
                'blockedBy' => $blocked->blockedBy?->key() ?? '',
            ],
            (int)($liveRecord['pid'] ?? 0)
        );

        $title = $this->recordTitle($publication, $liveRecord);
        $message = match (true) {
            $blocked->blockedBy !== null => sprintf($this->label($languageService, 'publishBlocked.dependent'), $title, $workspace, $this->recordTitle($blocked->blockedBy)),
            $blocked->state?->unverifiable === true => sprintf($this->label($languageService, 'publishBlocked.unverifiable'), $title, $workspace),
            default => sprintf($this->label($languageService, 'publishBlocked.conflicts'), $title, $workspace, $this->fieldLabels($languageService, $publication->table, $fields)),
        };
        $this->flashMessageService
            ->getMessageQueueByIdentifier(FlashMessageQueue::NOTIFICATION_QUEUE)
            ->enqueue(new FlashMessage($message, $this->label($languageService, 'publishBlocked.title'), ContextualFeedbackSeverity::ERROR, true));
    }

    private function logDetails(BlockedPublication $blocked): string
    {
        return match (true) {
            $blocked->blockedBy !== null => 'Record {table}:{uid} was not published from workspace "{workspace}": it is published together with the blocked record {blockedBy}',
            $blocked->state?->unverifiable === true => 'Record {table}:{uid} was not published from workspace "{workspace}": its changes cannot be determined',
            default => 'Record {table}:{uid} was not published from workspace "{workspace}": live changed the same fields ({fields})',
        };
    }

    /**
     * @param array<string, mixed>|null $liveRecord
     */
    private function recordTitle(Publication $publication, ?array $liveRecord = null): string
    {
        $liveRecord ??= BackendUtility::getRecord($publication->table, $publication->liveUid, '*', '', false) ?? [];
        $title = BackendUtility::getRecordTitle($publication->table, $liveRecord);
        return sprintf('%s [%s]', $title, $publication->key());
    }

    /**
     * @param list<string> $fields
     */
    private function fieldLabels(LanguageService $languageService, string $table, array $fields): string
    {
        $schema = $this->tcaSchemaFactory->get($table);
        return implode(', ', array_map(
            static fn(string $field): string => $schema->hasField($field) ? ($languageService->sL($schema->getField($field)->getLabel()) ?: $field) : $field,
            $fields
        ));
    }

    private function label(LanguageService $languageService, string $key): string
    {
        return $languageService->sL(self::LABELS . $key);
    }
}
