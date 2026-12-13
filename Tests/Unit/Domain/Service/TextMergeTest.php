<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Unit\Domain\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Model\MergeChunk;
use R3H6\WorkspacesGuard\Domain\Service\TextMerge;
use R3H6\WorkspacesGuard\Domain\Service\TextTokenizer;
use R3H6\WorkspacesGuard\Domain\Service\TokenDiff;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TextMergeTest extends UnitTestCase
{
    /**
     * Rows: original (null = unknown), workspace, live, expected chunks as
     * [kind, workspace text, live text], expected result with every
     * conflict written as "{workspace|live}".
     *
     * @return iterable<string, array{string|null, string, string, list<array{string, string, string}>, string}>
     */
    public static function merges(): iterable
    {
        yield 'non-overlapping changes merged' => [
            'one two three', 'one 2 three', 'one two 3',
            [['unchanged', 'one ', 'one '], ['workspace', '2', 'two'], ['unchanged', ' ', ' '], ['live', 'three', '3']],
            'one 2 3',
        ];
        yield 'overlapping changes' => [
            'one two three', 'one 2 three', 'one zwei three',
            [['unchanged', 'one ', 'one '], ['conflict', '2', 'zwei'], ['unchanged', ' three', ' three']],
            'one {2|zwei} three',
        ];
        yield 'same change on both sides' => [
            'one two', 'one 2', 'one 2',
            [['unchanged', 'one ', 'one '], ['same', '2', '2']],
            'one 2',
        ];
        yield 'HTML tags kept whole' => [
            '<p>Hello</p>', '<p class="lead">Hello</p>', '<p>Hello world</p>',
            [['workspace', '<p class="lead">', '<p>'], ['unchanged', 'Hello', 'Hello'], ['live', '', ' world'], ['unchanged', '</p>', '</p>']],
            '<p class="lead">Hello world</p>',
        ];
        yield 'adjacent edits are a conflict' => [
            'one two three', 'one 2 three', 'one two',
            [['unchanged', 'one ', 'one '], ['conflict', '2 three', 'two']],
            'one {2 three|two}',
        ];
        yield 'changes at the start and the end' => [
            'one two three', 'zero one two three', 'one two three four',
            [['workspace', 'zero ', ''], ['unchanged', 'one two three', 'one two three'], ['live', '', ' four']],
            'zero one two three four',
        ];
        yield 'empty original' => [
            '', 'a', 'b',
            [['conflict', 'a', 'b']],
            '{a|b}',
        ];
        yield 'unknown original: every difference is a conflict' => [
            null, 'one 2 three', 'one two 3',
            [['unchanged', 'one ', 'one '], ['conflict', '2', 'two'], ['unchanged', ' ', ' '], ['conflict', 'three', '3']],
            'one {2|two} {three|3}',
        ];
        yield 'unknown original: insert at the end' => [
            null, 'one', 'one two',
            [['unchanged', 'one', 'one'], ['conflict', '', ' two']],
            'one{| two}',
        ];
    }

    /**
     * @param list<array{string, string, string}> $expectedChunks
     */
    #[Test]
    #[DataProvider('merges')]
    public function mergesWorkspaceAndLiveChanges(?string $original, string $workspace, string $live, array $expectedChunks, string $expectedResult): void
    {
        $result = (new TextMerge(new TextTokenizer(), new TokenDiff()))->merge($original, $workspace, $live);

        self::assertSame($expectedChunks, array_map(
            static fn(MergeChunk $chunk): array => [$chunk->kind->value, $chunk->workspace, $chunk->live],
            $result->chunks
        ));
        self::assertSame($expectedResult, $this->resultText($result->chunks));
        self::assertSame(str_contains($expectedResult, '{'), $result->hasConflicts());
    }

    #[Test]
    public function changesOverTheEditLimitBecomeOneConflict(): void
    {
        $merge = new TextMerge(new TextTokenizer(), new TokenDiff(2));

        foreach (['three-way' => 'a b c d e', 'two-way' => null] as $case => $original) {
            $result = $merge->merge($original, 'a 1 c 2 e', 'a 3 c 4 e');
            self::assertSame(
                [['unchanged', 'a ', 'a '], ['conflict', '1 c 2', '3 c 4'], ['unchanged', ' e', ' e']],
                array_map(static fn(MergeChunk $chunk): array => [$chunk->kind->value, $chunk->workspace, $chunk->live], $result->chunks),
                $case . ': the differing middle is one conflict'
            );
        }
    }

    /**
     * @param list<MergeChunk> $chunks
     */
    private function resultText(array $chunks): string
    {
        return implode('', array_map(
            static fn(MergeChunk $chunk): string => $chunk->result ?? '{' . $chunk->workspace . '|' . $chunk->live . '}',
            $chunks
        ));
    }
}
