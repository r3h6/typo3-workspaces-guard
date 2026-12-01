<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\EventListener;

use R3H6\WorkspacesGuard\Domain\Repository\VersionStateRepository;
use R3H6\WorkspacesGuard\Domain\Service\VersionStateService;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Workspaces\Event\AfterRecordPublishedEvent;

/**
 * Publishing copies the version row, including its state, over the live
 * record and changes live for the versions in other workspaces.
 */
#[AsEventListener]
final readonly class RecomputeAfterPublish
{
    public function __construct(
        private VersionStateService $versionStateService,
        private VersionStateRepository $versionStateRepository,
    ) {}

    public function __invoke(AfterRecordPublishedEvent $event): void
    {
        $this->versionStateRepository->save($event->getTable(), $event->getRecordId(), null);
        $this->versionStateService->recomputeVersionsOf($event->getTable(), $event->getRecordId());
    }
}
