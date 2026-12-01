<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional\Command;

use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Command\RecomputeCommand;
use R3H6\WorkspacesGuard\Domain\Model\VersionState;
use R3H6\WorkspacesGuard\Domain\Repository\VersionStateRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RecomputeCommandTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['r3h6/workspaces-guard'];

    #[Test]
    public function recomputesVersionsCreatedBeforeInstallation(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Versions.csv');
        $command = new CommandTester($this->get(RecomputeCommand::class));

        self::assertSame(Command::SUCCESS, $command->execute(['--workspace' => '1']), 'recompute workspace 1');
        self::assertStringContainsString('Conflicting versions: 0', $command->getDisplay(), 'workspace 1: no conflict yet');
        self::assertStringContainsString('Unverifiable versions: 1', $command->getDisplay(), 'workspace 1: version without history');
        self::assertNull($this->state(25), 'version in workspace 2 is not recomputed when limited to workspace 1');
        self::assertSame(['header' => 'a'], $this->state(29)->changed, 'pre-existing version with history records the original');
        self::assertSame([], $this->state(27)->changed, 'pre-existing version without history and without difference has no changes');
        self::assertTrue($this->state(23)->unverifiable, 'pre-existing version without history and with difference is unverifiable');

        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->update('tt_content', ['header' => 'c'], ['uid' => 20]);
        self::assertSame(Command::SUCCESS, $command->execute([]), 'recompute all workspaces');
        self::assertStringContainsString('Conflicting versions: 2', $command->getDisplay(), 'live change by SQL and conflict in workspace 2');
        self::assertStringContainsString('Unverifiable versions: 1', $command->getDisplay(), 'all workspaces: one unverifiable version');
        self::assertSame(['header'], $this->state(21)->conflicts, 'live changed by a direct database update');
    }

    private function state(int $uid): ?VersionState
    {
        return $this->get(VersionStateRepository::class)->find('tt_content', $uid);
    }
}
