<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Unit\Domain\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Model\VersionState;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class VersionStateTest extends UnitTestCase
{
    /**
     * @return iterable<string, array{VersionState}>
     */
    public static function states(): iterable
    {
        yield 'changed fields with conflicts' => [new VersionState(['header' => 'Intro', 'bodytext' => 'Text'], ['header'], false, 1764500000)];
        yield 'original NULL distinct from empty string' => [new VersionState(['subheader' => null, 'header' => ''], [], false, 1)];
        yield 'unknown changes' => [new VersionState(null, [], true, 1)];
        yield 'no changes' => [new VersionState([], [], false, 1)];
    }

    #[Test]
    #[DataProvider('states')]
    public function survivesJsonRoundTrip(VersionState $state): void
    {
        $json = json_encode($state->toArray(), JSON_THROW_ON_ERROR);

        self::assertEquals($state, VersionState::fromArray(json_decode($json, true, 512, JSON_THROW_ON_ERROR)));
    }

    #[Test]
    public function serializesToTheDocumentedFormat(): void
    {
        $state = new VersionState(['header' => 'Intro'], ['header'], false, 1764500000);

        self::assertSame(
            ['changed' => ['header' => ['original' => 'Intro']], 'conflicts' => ['header'], 'unverifiable' => false, 'checked' => 1764500000],
            json_decode(json_encode($state->toArray(), JSON_THROW_ON_ERROR), true)
        );
    }

    #[Test]
    public function serializesUnknownChangesAsNull(): void
    {
        self::assertNull((new VersionState(null, [], true, 1))->toArray()['changed']);
    }

    #[Test]
    public function serializesNoChangesAsEmptyObject(): void
    {
        self::assertSame('{}', json_encode((new VersionState([], [], false, 1))->toArray()['changed']));
    }

    #[Test]
    public function isBlockedByConflictsOrUnknownChanges(): void
    {
        self::assertFalse((new VersionState(['header' => 'a'], [], false, 1))->isBlocked(), 'no conflict');
        self::assertTrue((new VersionState(['header' => 'a'], ['header'], false, 1))->isBlocked(), 'conflict');
        self::assertTrue((new VersionState(null, [], true, 1))->isBlocked(), 'unverifiable');
    }
}
