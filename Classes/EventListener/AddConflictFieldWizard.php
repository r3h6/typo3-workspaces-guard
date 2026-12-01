<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Configuration\Event\AfterTcaCompilationEvent;

/**
 * Adds the conflict field wizard to every column of workspace-aware tables,
 * including tables of extensions loaded later.
 */
#[AsEventListener]
final readonly class AddConflictFieldWizard
{
    public const RENDER_TYPE = 'workspacesGuardConflict';

    public function __invoke(AfterTcaCompilationEvent $event): void
    {
        $tca = $event->getTca();
        foreach ($tca as $table => $configuration) {
            if (!($configuration['ctrl']['versioningWS'] ?? false)) {
                continue;
            }
            foreach (array_keys($configuration['columns'] ?? []) as $field) {
                $tca[$table]['columns'][$field]['config']['fieldWizard'][self::RENDER_TYPE] = ['renderType' => self::RENDER_TYPE];
            }
        }
        $event->setTca($tca);
    }
}
