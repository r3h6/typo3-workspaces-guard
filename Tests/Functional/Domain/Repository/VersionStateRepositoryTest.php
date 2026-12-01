<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional\Domain\Repository;

use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Model\VersionState;
use R3H6\WorkspacesGuard\Domain\Repository\VersionStateRepository;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class VersionStateRepositoryTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['r3h6/workspaces-guard'];

    #[Test]
    public function readsAndWritesTheStateColumn(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/History.csv');
        $repository = $this->get(VersionStateRepository::class);
        $tstampBefore = $this->tstamp(12);

        self::assertNull($repository->find('tt_content', 12), 'tt_content:12 has no state yet');

        $state = new VersionState(['header' => 'Intro'], ['header'], false, 1764500000);
        $repository->save('tt_content', 12, $state);
        self::assertEquals($state, $repository->find('tt_content', 12), 'state of tt_content:12 is stored');
        self::assertSame($tstampBefore, $this->tstamp(12), 'saving the state leaves tstamp of tt_content:12 untouched');
        self::assertNull($repository->find('tt_content', 10), 'live tt_content:10 is not touched');

        $repository->save('tt_content', 12, null);
        self::assertNull($repository->find('tt_content', 12), 'state of tt_content:12 is cleared');
    }

    private function tstamp(int $uid): int
    {
        return (int)$this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->executeQuery('SELECT tstamp FROM tt_content WHERE uid = ?', [$uid])->fetchOne();
    }
}
