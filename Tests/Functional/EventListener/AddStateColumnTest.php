<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional\EventListener;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class AddStateColumnTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['r3h6/workspaces-guard'];

    #[Test]
    public function stateColumnExistsOnWorkspaceAwareTablesOnly(): void
    {
        $expectations = ['pages' => true, 'tt_content' => true, 'be_groups' => false];
        foreach ($expectations as $table => $expected) {
            $columns = GeneralUtility::makeInstance(ConnectionPool::class)
                ->getConnectionForTable($table)
                ->createSchemaManager()
                ->listTableColumns($table);
            self::assertSame(
                $expected,
                array_key_exists('tx_workspacesguard_state', $columns),
                $table . ($expected ? ' has' : ' has no') . ' state column'
            );
        }
    }
}
