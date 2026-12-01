<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FixtureTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['r3h6/workspaces-guard'];

    #[Test]
    public function editorHasAccessToBothWorkspaces(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Scenario.csv');
        $editor = $this->setUpBackendUser(2);

        foreach ([1, 2] as $workspace) {
            self::assertNotFalse($editor->checkWorkspace($workspace), 'editor can access workspace ' . $workspace);
        }
    }
}
