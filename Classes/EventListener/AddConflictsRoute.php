<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\EventListener;

use R3H6\WorkspacesGuard\Controller\OverviewController;
use TYPO3\CMS\Backend\Module\BeforeModuleCreationEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Information\Typo3Version;

/**
 * Adds the conflicts view as the route "conflicts" to the core workspaces
 * module, so the module stays selected and keeps its page tree and access.
 */
#[AsEventListener]
final readonly class AddConflictsRoute
{
    /**
     * The identifier of the core workspaces module, which v14 renamed.
     */
    public static function module(): string
    {
        return (new Typo3Version())->getMajorVersion() >= 14 ? 'workspaces_publish' : 'workspaces_admin';
    }

    public static function route(): string
    {
        return self::module() . '.conflicts';
    }

    public function __invoke(BeforeModuleCreationEvent $event): void
    {
        if ($event->getIdentifier() !== self::module()) {
            return;
        }
        $routes = $event->getConfigurationValue('routes', []);
        $routes['conflicts'] = ['target' => OverviewController::class . '::handleRequest'];
        $event->setConfigurationValue('routes', $routes);
    }
}
