<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\EventListener;

use R3H6\WorkspacesGuard\Controller\OverviewController;
use TYPO3\CMS\Backend\Module\BeforeModuleCreationEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Adds the conflicts view as the route "conflicts" to the core workspaces
 * module, so the module stays selected and keeps its page tree and access.
 */
#[AsEventListener]
final readonly class AddConflictsRoute
{
    public const MODULE = 'workspaces_admin';
    public const ROUTE = self::MODULE . '.conflicts';

    public function __invoke(BeforeModuleCreationEvent $event): void
    {
        if ($event->getIdentifier() !== self::MODULE) {
            return;
        }
        $routes = $event->getConfigurationValue('routes', []);
        $routes['conflicts'] = ['target' => OverviewController::class . '::handleRequest'];
        $event->setConfigurationValue('routes', $routes);
    }
}
