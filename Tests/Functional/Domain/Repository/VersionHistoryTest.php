<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional\Domain\Repository;

use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Repository\VersionHistory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class VersionHistoryTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['r3h6/workspaces-guard'];

    #[Test]
    public function readsEarliestOriginalPerFieldFromUpdateRows(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/History.csv');
        $history = $this->get(VersionHistory::class);

        self::assertSame(
            ['header' => 'Intro', 'l18n_diffsource' => '', 'bodytext' => 'Live text', 'hidden' => '0'],
            $history->originals('tt_content', 12),
            'earliest original per field of version tt_content:12, as strings, ignoring the insert row, live history and other tables'
        );
        self::assertNull($history->originals('tt_content', 99), 'no history for tt_content:99');
        self::assertNull($history->originals('tt_content', 13), 'history of tt_content:13 lost its insert row, so earlier changes may be missing');
    }
}
