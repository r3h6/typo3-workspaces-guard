<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Hook;

use R3H6\WorkspacesGuard\Domain\Model\Publication;
use R3H6\WorkspacesGuard\Domain\Service\PublishGuard;
use R3H6\WorkspacesGuard\Messaging\PublishOutcomeNotifier;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\DataHandling\DataHandler;

/**
 * Guards every publish through the DataHandler. Registered after the hook of
 * ext:workspaces, so the command map already contains dependent records.
 */
#[Autoconfigure(public: true, shared: false)]
final readonly class PublishGuardHook
{
    private const PUBLISH_ACTIONS = ['publish', 'swap'];

    public function __construct(
        private PublishGuard $publishGuard,
        private PublishOutcomeNotifier $notifier,
    ) {}

    public function processCmdmap_beforeStart(DataHandler $dataHandler): void
    {
        $publications = [];
        foreach ($dataHandler->cmdmap as $table => $commands) {
            foreach ($commands as $liveUid => $command) {
                $version = $command['version'] ?? [];
                if (in_array($version['action'] ?? '', self::PUBLISH_ACTIONS, true)) {
                    $publications[] = new Publication((string)$table, (int)$liveUid, (int)$version['swapWith']);
                }
            }
        }
        $report = $this->publishGuard->guard($publications);
        foreach ($report->blocked as $blocked) {
            unset($dataHandler->cmdmap[$blocked->publication->table][$blocked->publication->liveUid]);
        }
        $this->notifier->notify($report, $dataHandler);
    }
}
