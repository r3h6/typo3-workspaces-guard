<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Unit\Domain\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Model\MergeChunk;
use R3H6\WorkspacesGuard\Domain\Service\ListMerge;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ListMergeTest extends UnitTestCase
{
    /**
     * Rows: original (null = unknown), workspace, live, expected chunks as
     * [kind, workspace item, live item], expected merged list (null while
     * a conflict is undecided).
     *
     * @return iterable<string, array{string|null, string, string, list<array{string, string, string}>, string|null}>
     */
    public static function merges(): iterable
    {
        yield 'live added an item' => [
            '1', '1', '2,1',
            [['live', '', '2'], ['unchanged', '1', '1']],
            '2,1',
        ];
        yield 'both added different items' => [
            '1', '1,3', '2,1',
            [['live', '', '2'], ['unchanged', '1', '1'], ['workspace', '3', '']],
            '2,1,3',
        ];
        yield 'workspace removed, live added' => [
            '1', '', '1,2',
            [['workspace', '', '1'], ['live', '', '2']],
            '2',
        ];
        yield 'live removed, workspace added' => [
            '1,2', '1,2,3', '2',
            [['unchanged', '2', '2'], ['live', '1', ''], ['workspace', '3', '']],
            '2,3',
        ];
        yield 'same change on both sides' => [
            '1,2', '1,3', '3,1',
            [['same', '3', '3'], ['unchanged', '1', '1'], ['same', '', '']],
            '3,1',
        ];
        yield 'unknown original' => [
            null, '1', '2',
            [['conflict', '', '2'], ['conflict', '1', '']],
            null,
        ];
        yield 'unknown original keeps items in both sides' => [
            null, '1,3', '2,1',
            [['conflict', '', '2'], ['unchanged', '1', '1'], ['conflict', '3', '']],
            null,
        ];
    }

    /**
     * @param list<array{string, string, string}> $expectedChunks
     */
    #[Test]
    #[DataProvider('merges')]
    public function mergesItemByItem(?string $original, string $workspace, string $live, array $expectedChunks, ?string $expectedText): void
    {
        $merge = (new ListMerge())->merge($original, $workspace, $live);

        self::assertSame(
            $expectedChunks,
            array_map(static fn(MergeChunk $chunk): array => [$chunk->kind->value, $chunk->workspace, $chunk->live], $merge->chunks),
            'one chunk per item, live order first'
        );
        self::assertSame($expectedText, $merge->text, 'merged list');
        self::assertSame(',', $merge->separator, 'list separator');
    }
}
