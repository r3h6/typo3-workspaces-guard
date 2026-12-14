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
        self::assertStringContainsString('Unverifiable versions: 2', $command->getDisplay(), 'workspace 1: version without history and version with partly cleaned-up history');
        self::assertNull($this->state(25), 'version in workspace 2 is not recomputed when limited to workspace 1');
        self::assertSame(['header' => 'a'], $this->state(29)->changed, 'pre-existing version with history records the original');
        self::assertSame([], $this->state(27)->changed, 'pre-existing version without history and without difference has no changes');
        self::assertTrue($this->state(23)->unverifiable, 'pre-existing version without history and with difference is unverifiable');
        self::assertTrue($this->state(31)->unverifiable, 'pre-existing version whose history lost the rows before its last change is unverifiable');

        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->update('tt_content', ['header' => 'c'], ['uid' => 20]);
        self::assertSame(Command::SUCCESS, $command->execute([]), 'recompute all workspaces');
        self::assertStringContainsString('Conflicting versions: 2', $command->getDisplay(), 'live change by SQL and conflict in workspace 2');
        self::assertStringContainsString('Unverifiable versions: 2', $command->getDisplay(), 'all workspaces: two unverifiable versions');
        self::assertSame(['header'], $this->state(21)->conflicts, 'live changed by a direct database update');

        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->delete('tt_content', ['uid' => 20]);
        self::assertSame(Command::SUCCESS, $command->execute([]), 'recompute all workspaces after live record tt_content:20 of version 21 was deleted by SQL');
        self::assertStringContainsString('Conflicting versions: 1', $command->getDisplay(), 'version 21 without live record is skipped, the conflict in workspace 2 is still found');
    }

    private function state(int $uid): ?VersionState
    {
        return $this->get(VersionStateRepository::class)->find('tt_content', $uid);
    }
}
